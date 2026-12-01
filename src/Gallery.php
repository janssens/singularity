<?php
declare(strict_types=1);

/** Logique métier : file FIFO, publication, modération, likes, vues, requêtes d'affichage. */
final class Gallery
{
    private const SEL = "SELECT i.*, COALESCE(u.pseudo, u.pseudo_defaut) AS auteur, COALESCE(i.visibilite, u.visibilite) AS vis_eff
                         FROM images i JOIN users u ON u.id = i.auteur_id";

    // ------------------------------------------------------------------ visibilité

    /**
     * Visibilités :
     *  - public    : tout le monde, y compris les visiteurs anonymes (seules ces images ont des pages statiques)
     *  - restreint : les comptes ayant au moins une image publiée
     *  - prive     : l'auteur et ses abonnés réciproques (il me suit et je le suis)
     * L'auteur voit toujours ses propres images.
     */
    public const VISIBILITES = ['public', 'restreint', 'prive'];

    /** Condition SQL de visibilité pour un visiteur (null = anonyme / page statique). */
    public static function visSql(?array $viewer): array
    {
        $vis = 'COALESCE(i.visibilite, u.visibilite)';
        if (!$viewer) return ["$vis = 'public'", []];
        $id = (int)$viewer['id'];
        return ["($vis = 'public' OR i.auteur_id = $id"
            . ($viewer['a_publie'] ? " OR $vis = 'restreint'" : '')
            . " OR ($vis = 'prive'"
            . " AND EXISTS (SELECT 1 FROM follows f1 WHERE f1.follower_id = $id AND f1.followee_id = i.auteur_id)"
            . " AND EXISTS (SELECT 1 FROM follows f2 WHERE f2.follower_id = i.auteur_id AND f2.followee_id = $id)))", []];
    }

    public static function mutual(int $a, int $b): bool
    {
        return (bool)Db::val('SELECT 1 FROM follows f1 JOIN follows f2 ON f2.follower_id = f1.followee_id AND f2.followee_id = f1.follower_id
                              WHERE f1.follower_id = ? AND f1.followee_id = ?', [$a, $b]);
    }

    public static function get(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{6,20}$/', $id)) return null;
        return Db::one(self::SEL . ' WHERE i.id = ?', [$id]);
    }

    public static function canView(array $img, ?array $viewer): bool
    {
        if ($viewer && (int)$img['auteur_id'] === (int)$viewer['id']) return true;
        if ($img['statut'] !== 'publiee') return false;
        if ($img['vis_eff'] === 'public') return true;
        if (!$viewer) return false;
        if ($img['vis_eff'] === 'restreint') return $viewer['a_publie'];
        return self::mutual((int)$viewer['id'], (int)$img['auteur_id']); // prive
    }

    // ------------------------------------------------------------------ soumission & file FIFO

    /**
     * Jours passés libres, pour publier a posteriori : de la veille jusqu'à l'arrivée du
     * compte, sans aucune photo occupant ce jour (créneau attribué ou jour déjà paru).
     * @return array<string> jours Y-m-d, du plus récent au plus ancien
     */
    public static function freeDates(array $user): array
    {
        // Le rattrapage publie immédiatement à la date choisie : réservé aux comptes qui le peuvent.
        if (!$user['charte_validee'] || !$user['approuve']) return [];
        $start = date('Y-m-d', (int)$user['created_at']);
        $taken = [];
        foreach (Db::all('SELECT date_prevue AS d FROM images WHERE auteur_id = ?
                          UNION SELECT jour_publication FROM images WHERE auteur_id = ? AND jour_publication IS NOT NULL',
            [$user['id'], $user['id']]) as $r) $taken[$r['d']] = true;
        $out = [];
        for ($d = U::addDays(U::today(), -1); $d >= $start && count($out) < 500; $d = U::addDays($d, -1)) {
            if (!isset($taken[$d])) $out[] = $d;
        }
        return $out;
    }

    /**
     * @param string|null $jour jour passé libre demandé (rattrapage) ; sinon comportement par défaut
     * @return array|string image créée, ou message d'erreur
     */
    public static function submit(array $user, string $data, string $titre, ?string $jour = null)
    {
        if ($user['banni'] || Users::isBanned($user['email_hash'])) return 'Ce compte ne peut plus publier.';
        if ($err = Images::check($data)) return $err;

        $titre = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $titre) ?? '';
        $titre = mb_substr(trim(preg_replace('/\s+/u', ' ', $titre)), 0, 140);
        $jour = self::validBackdate($user, $jour);

        do { $id = U::rid(10); } while (Db::val('SELECT 1 FROM images WHERE id = ?', [$id]));
        $dims = Images::process($id, $data);

        try {
            Db::tx(function () use ($user, $id, $titre, $dims, $jour) {
                $last = Db::val('SELECT MAX(date_prevue) FROM images WHERE auteur_id = ?', [$user['id']]);
                $today = U::today();
                $slot = $jour ?? (($last && $last >= $today) ? U::addDays($last, 1) : $today);
                $needMod = !$user['approuve'] && !Db::val(
                    "SELECT 1 FROM images WHERE auteur_id = ? AND a_moderer = 1 AND statut = 'en_attente'", [$user['id']]);
                Db::q('INSERT INTO images(id, auteur_id, titre, width, height, tw, th, date_creation, date_prevue, a_moderer)
                       VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$id, $user['id'], $titre, $dims['width'], $dims['height'], $dims['tw'], $dims['th'], time(), $slot, $needMod ? 1 : 0]);
            });
        } catch (Throwable $e) {
            Images::deleteFiles($id);
            // Course : le jour demandé vient d'être pris par un autre envoi du même compte
            if (str_contains($e->getMessage(), 'UNIQUE constraint failed') && str_contains($e->getMessage(), 'date_prevue')) {
                return 'Ce jour n\'est plus libre : rechargez la page et choisissez-en un autre.';
            }
            throw $e;
        }

        $img = self::get($id);
        if ($img['a_moderer'] && $user['charte_validee']) self::sendModeration($img, 'premiere');
        if ($jour) self::publish($id, $jour); // rattrapage : publication immédiate, à la date choisie
        else self::publishDue((int)$user['id']);
        return self::get($id);
    }

    /**
     * Jour de rattrapage demandé : accepté seulement s'il est strictement passé,
     * postérieur à l'arrivée du compte, encore libre, et si la publication peut être
     * immédiate (charte validée, compte approuvé). Sinon null : la date est ignorée,
     * sans bloquer l'envoi, et l'image suit le comportement par défaut.
     */
    private static function validBackdate(array $user, ?string $jour): ?string
    {
        $jour = trim((string)$jour);
        if ($jour === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour)) return null;
        if (!$user['charte_validee'] || !$user['approuve']) return null;
        if ($jour >= U::today()) return null; // ni aujourd'hui (c'est le défaut), ni le futur
        if ($jour < date('Y-m-d', (int)$user['created_at'])) return null;
        if (Db::val('SELECT 1 FROM images WHERE auteur_id = ? AND (date_prevue = ? OR jour_publication = ?)', [$user['id'], $jour, $jour])) return null;
        return $jour;
    }

    /** Après validation de la charte : la première photo part en modération. */
    public static function afterCharte(int $userId): void
    {
        $img = Db::one("SELECT id FROM images WHERE auteur_id = ? AND a_moderer = 1 AND statut = 'en_attente'", [$userId]);
        if ($img) self::sendModeration(self::get($img['id']), 'premiere');
        self::publishDue($userId);
    }

    /** Dépile la file : au plus une publication par jour et par utilisateur. */
    public static function publishDue(?int $userId = null): int
    {
        $today = U::today();
        $sql = "SELECT DISTINCT i.auteur_id FROM images i JOIN users u ON u.id = i.auteur_id
                WHERE i.statut = 'en_attente' AND i.date_prevue <= ? AND u.approuve = 1 AND u.charte_validee = 1 AND u.banni = 0";
        $p = [$today];
        if ($userId) { $sql .= ' AND i.auteur_id = ?'; $p[] = $userId; }
        $n = 0;
        foreach (Db::all($sql, $p) as $r) {
            if (Db::val('SELECT 1 FROM images WHERE auteur_id = ? AND jour_publication = ?', [$r['auteur_id'], $today])) continue;
            $img = Db::one("SELECT id FROM images WHERE auteur_id = ? AND statut = 'en_attente' AND date_prevue <= ?
                            ORDER BY date_prevue, date_creation LIMIT 1", [$r['auteur_id'], $today]);
            if ($img) { self::publish($img['id']); $n++; }
        }
        return $n;
    }

    /** $jour fixe la ligne du jour où la photo paraît (rattrapage) ; sinon le jour même. */
    private static function publish(string $id, ?string $jour = null): void
    {
        Db::q("UPDATE images SET statut = 'publiee', date_publication = ?, jour_publication = ?, a_moderer = 0, dirty = 1 WHERE id = ?",
            [time(), $jour ?: U::today(), $id]);
        $img = self::get($id);
        Images::place($id, $img['vis_eff'] === 'public');
        Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$img['auteur_id']]);
        Db::homeDirty();
        Builder::photo($id); // page individuelle générée immédiatement
    }

    // ------------------------------------------------------------------ suppression

    public static function delete(array $user, string $id): string
    {
        $img = Db::one('SELECT * FROM images WHERE id = ? AND auteur_id = ?', [$id, $user['id']]);
        if (!$img) return 'Photo introuvable.';
        if ($img['statut'] === 'en_attente') {
            // Le créneau (date_prevue) est conservé : la suppression laisse un vide ce jour-là
            Db::q("UPDATE images SET statut = 'supprimee', a_moderer = 0 WHERE id = ?", [$id]);
            Images::deleteFiles($id);
            if ($img['a_moderer']) self::promoteModeration((int)$user['id']);
            return 'Photo retirée de la file d\'attente.';
        }
        if ($img['statut'] === 'publiee') {
            if (!$img['supprimer_le']) Db::q('UPDATE images SET supprimer_le = ? WHERE id = ?', [U::tomorrowStart(), $id]);
            return 'La photo sera supprimée demain.';
        }
        return 'Cette photo ne peut pas être supprimée.';
    }

    public static function cancelDelete(array $user, string $id): void
    {
        Db::q("UPDATE images SET supprimer_le = NULL WHERE id = ? AND auteur_id = ? AND statut = 'publiee'", [$id, $user['id']]);
    }

    private static function promoteModeration(int $userId): void
    {
        $u = Users::get($userId);
        if (!$u || $u['approuve']) return;
        $next = Db::one("SELECT id FROM images WHERE auteur_id = ? AND statut = 'en_attente' ORDER BY date_prevue, date_creation LIMIT 1", [$userId]);
        if (!$next) return;
        Db::q('UPDATE images SET a_moderer = 1 WHERE id = ?', [$next['id']]);
        if ($u['charte_validee']) self::sendModeration(self::get($next['id']), 'premiere');
    }

    /** Exécute les suppressions différées arrivées à échéance. */
    public static function processDeletions(): int
    {
        $rows = Db::all("SELECT id, auteur_id FROM images WHERE statut = 'publiee' AND supprimer_le IS NOT NULL AND supprimer_le <= ?", [time()]);
        foreach ($rows as $r) {
            Db::q("UPDATE images SET statut = 'supprimee', supprimer_le = NULL WHERE id = ?", [$r['id']]);
            Db::q('DELETE FROM likes WHERE image_id = ?', [$r['id']]);
            Db::q('DELETE FROM views WHERE image_id = ?', [$r['id']]);
            Images::deleteFiles($r['id']);
            U::unlink(Builder::photoPath($r['id']));
            Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$r['auteur_id']]);
        }
        if ($rows) Db::homeDirty();
        return count($rows);
    }

    public static function setVisibility(array $user, string $id, string $vis): void
    {
        $v = in_array($vis, self::VISIBILITES, true) ? $vis : null; // autre valeur = hérite du compte
        $img = Db::one('SELECT * FROM images WHERE id = ? AND auteur_id = ?', [$id, $user['id']]);
        if (!$img) return;
        Db::q('UPDATE images SET visibilite = ?, dirty = 1 WHERE id = ?', [$v, $id]);
        $img = self::get($id);
        if ($img['statut'] === 'publiee') Images::place($id, $img['vis_eff'] === 'public');
        Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$user['id']]);
        Db::homeDirty();
    }

    // ------------------------------------------------------------------ modération

    public static function adminLink(string $action, string $imgId, string $kind): string
    {
        return url('/admin?' . http_build_query(['a' => $action, 'i' => $imgId, 'k' => $kind, 's' => self::adminSig($action, $imgId, $kind)]));
    }

    public static function adminSig(string $a, string $i, string $k): string
    {
        return substr(U::hmac("$a|$i|$k", 'admin'), 0, 40);
    }

    public static function sendModeration(array $img, string $kind, string $note = ''): void
    {
        $lbl = $kind === 'premiere' ? 'Première photo à modérer' : 'Signalement';
        $txt = "$lbl — " . cfg('site_name') . "\n\n"
            . "Auteur : @" . $img['auteur'] . "\nTitre : " . $img['titre'] . "\nPage : " . url('/photo/' . $img['id']) . "\n"
            . ($note ? "\n$note\n" : '')
            . "\nACCEPTER : " . self::adminLink('accepter', $img['id'], $kind) . "\n"
            . "\nBANNIR   : " . self::adminLink('bannir', $img['id'], $kind) . "\n";
        $att = [];
        $orig = Images::original($img['id']);
        if (is_file($orig)) $att[] = ['name' => $img['id'] . '.jpg', 'type' => 'image/jpeg', 'data' => file_get_contents($orig)];
        Mailer::send(cfg('admin_email'), '[' . cfg('site_name') . "] $lbl : " . mb_substr($img['titre'], 0, 60), $txt, $att);
    }

    public static function adminDo(string $action, string $id, string $kind): string
    {
        $img = self::get($id);
        if (!$img) return 'Image introuvable (déjà supprimée ?).';
        if ($action === 'accepter') {
            if ($kind === 'premiere') {
                Db::q('UPDATE users SET approuve = 1 WHERE id = ?', [$img['auteur_id']]);
                Db::q('UPDATE images SET a_moderer = 0 WHERE auteur_id = ?', [$img['auteur_id']]);
                self::publishDue((int)$img['auteur_id']);
                return 'Compte approuvé. La photo est publiée (ou le sera à son tour dans la file).';
            }
            return 'Signalement classé : la photo reste en ligne.';
        }
        if ($action === 'bannir') {
            self::ban((int)$img['auteur_id']);
            return 'Compte banni, photos retirées.';
        }
        return 'Action inconnue.';
    }

    public static function ban(int $userId): void
    {
        $u = Users::get($userId);
        if (!$u) return;
        Db::q('UPDATE users SET banni = 1 WHERE id = ?', [$userId]);
        Db::q('INSERT OR IGNORE INTO bans(email_hash, created_at) VALUES (?, ?)', [$u['email_hash'], time()]);
        foreach (Db::all("SELECT id FROM images WHERE auteur_id = ? AND statut IN ('publiee','en_attente')", [$userId]) as $img) {
            Db::q("UPDATE images SET statut = 'moderee', a_moderer = 0 WHERE id = ?", [$img['id']]);
            Images::place($img['id'], false);
            U::unlink(Builder::photoPath($img['id']));
        }
        Db::q('DELETE FROM sessions WHERE user_id = ?', [$userId]);
        U::unlink(Builder::profilePath($u['nom']));
        Db::homeDirty();
    }

    public static function report(array $img, ?array $viewer, string $motif): bool
    {
        $who = $viewer ? 'u' . $viewer['id'] : U::ip();
        if (!U::rate("report|$who|" . $img['id'], 1, 86400 * 30) || !U::rate("report|$who", 10, 3600)) return false;
        $note = 'Signalé par ' . ($viewer ? '@' . $viewer['nom'] : 'un visiteur anonyme')
            . ($motif !== '' ? "\nMotif : " . mb_substr($motif, 0, 500) : '');
        self::sendModeration($img, 'signalement', $note);
        return true;
    }

    // ------------------------------------------------------------------ interactions

    /** @return array{liked: bool, likes: int} */
    public static function like(array $user, array $img, ?bool $on = null): array
    {
        $has = (bool)Db::val('SELECT 1 FROM likes WHERE user_id = ? AND image_id = ?', [$user['id'], $img['id']]);
        $on ??= !$has;
        if ($on !== $has) {
            Db::tx(function () use ($on, $user, $img) {
                if ($on) Db::q('INSERT OR IGNORE INTO likes(user_id, image_id, created_at) VALUES (?,?,?)', [$user['id'], $img['id'], time()]);
                else Db::q('DELETE FROM likes WHERE user_id = ? AND image_id = ?', [$user['id'], $img['id']]);
                Db::q('UPDATE images SET likes = (SELECT COUNT(*) FROM likes WHERE image_id = ?), dirty = 1 WHERE id = ?', [$img['id'], $img['id']]);
                Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$img['auteur_id']]);
            });
            Db::homeDirty();
        }
        return ['liked' => $on, 'likes' => (int)Db::val('SELECT likes FROM images WHERE id = ?', [$img['id']])];
    }

    public static function liked(?array $user, string $imgId): bool
    {
        return $user && Db::val('SELECT 1 FROM likes WHERE user_id = ? AND image_id = ?', [$user['id'], $imgId]);
    }

    public static function follow(array $user, int $authorId, ?bool $on = null): bool
    {
        if ($authorId === (int)$user['id']) return false;
        $has = self::follows($user, $authorId);
        $on ??= !$has;
        if ($on && !$has) Db::q('INSERT OR IGNORE INTO follows(follower_id, followee_id, created_at) VALUES (?,?,?)', [$user['id'], $authorId, time()]);
        if (!$on && $has) Db::q('DELETE FROM follows WHERE follower_id = ? AND followee_id = ?', [$user['id'], $authorId]);
        return $on;
    }

    public static function follows(?array $user, int $authorId): bool
    {
        return $user && Db::val('SELECT 1 FROM follows WHERE follower_id = ? AND followee_id = ?', [$user['id'], $authorId]);
    }

    /** Compteur de vues, sans doublon (utilisateur, ou empreinte IP+navigateur hashée). */
    public static function view(string $id, ?array $viewer): void
    {
        $img = Db::one("SELECT id, auteur_id FROM images WHERE id = ? AND statut = 'publiee'", [$id]);
        if (!$img || ($viewer && (int)$viewer['id'] === (int)$img['auteur_id'])) return;
        $vh = $viewer ? U::hmac('u' . $viewer['id'], 'view') : U::hmac(U::ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'view');
        $st = Db::q('INSERT OR IGNORE INTO views(image_id, viewer_hash) VALUES (?, ?)', [$id, substr($vh, 0, 32)]);
        if ($st->rowCount() > 0) {
            Db::q('UPDATE images SET vues = vues + 1, dirty = 1 WHERE id = ?', [$id]);
            Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$img['auteur_id']]);
        }
    }

    // ------------------------------------------------------------------ requêtes d'affichage

    /**
     * Lignes de la home : une ligne par jour, tri likes desc puis heure de publication asc.
     * @return array{days: array<string, array>, more: bool}
     */
    public static function home(?array $viewer, int $page = 1, bool $abonnements = false): array
    {
        [$vis, $p] = self::visSql($viewer);
        $where = "i.statut = 'publiee' AND u.banni = 0 AND $vis";
        if ($abonnements && $viewer) {
            $where .= ' AND i.auteur_id IN (SELECT followee_id FROM follows WHERE follower_id = ?)';
            $p[] = $viewer['id'];
        }
        $n = (int)cfg('days_per_page', 30);
        $days = Db::q("SELECT DISTINCT i.jour_publication FROM images i JOIN users u ON u.id = i.auteur_id
                       WHERE $where ORDER BY i.jour_publication DESC LIMIT " . ($n + 1) . ' OFFSET ' . (($page - 1) * $n), $p)
            ->fetchAll(PDO::FETCH_COLUMN);
        $more = count($days) > $n;
        $days = array_slice($days, 0, $n);
        if (!$days) return ['days' => [], 'more' => false];

        $in = implode(',', array_fill(0, count($days), '?'));
        $rows = Db::all(self::SEL . " WHERE $where AND i.jour_publication IN ($in)
                        ORDER BY i.jour_publication DESC, i.likes DESC, i.date_publication ASC, i.id ASC", array_merge($p, $days));
        $out = [];
        foreach ($rows as $r) $out[$r['jour_publication']][] = $r;
        return ['days' => $out, 'more' => $more];
    }

    /** Photo suivante (dir = 1) ou précédente (dir = -1) selon l'ordre de la home. */
    public static function neighbor(array $img, int $dir, ?array $viewer): ?string
    {
        [$vis, $p] = self::visSql($viewer);
        $base = "SELECT i.id FROM images i JOIN users u ON u.id = i.auteur_id WHERE i.statut = 'publiee' AND u.banni = 0 AND $vis";
        $L = (int)$img['likes']; $D = (int)$img['date_publication']; $I = $img['id']; $J = $img['jour_publication'];
        if ($dir > 0) {
            $same = "$base AND i.jour_publication = ? AND (i.likes < ? OR (i.likes = ? AND (i.date_publication > ? OR (i.date_publication = ? AND i.id > ?))))
                     ORDER BY i.likes DESC, i.date_publication ASC, i.id ASC LIMIT 1";
            $other = "$base AND i.jour_publication < ? ORDER BY i.jour_publication DESC, i.likes DESC, i.date_publication ASC, i.id ASC LIMIT 1";
        } else {
            $same = "$base AND i.jour_publication = ? AND (i.likes > ? OR (i.likes = ? AND (i.date_publication < ? OR (i.date_publication = ? AND i.id < ?))))
                     ORDER BY i.likes ASC, i.date_publication DESC, i.id DESC LIMIT 1";
            $other = "$base AND i.jour_publication > ? ORDER BY i.jour_publication ASC, i.likes ASC, i.date_publication DESC, i.id DESC LIMIT 1";
        }
        $r = Db::val($same, array_merge($p, [$J, $L, $L, $D, $D, $I]));
        return $r ?: (Db::val($other, array_merge($p, [$J])) ?: null);
    }

    public static function profile(array $author, ?array $viewer): array
    {
        [$vis, $p] = self::visSql($viewer);
        // Par jour de publication (la date occupée) puis par heure réelle : le profil suit le calendrier
        return Db::all(self::SEL . " WHERE i.auteur_id = ? AND i.statut = 'publiee' AND $vis
                        ORDER BY i.jour_publication DESC, i.date_publication DESC",
            array_merge([$author['id']], $p));
    }

    public static function stats(int $authorId): array
    {
        return Db::one("SELECT COALESCE(SUM(likes),0) AS likes, COALESCE(SUM(vues),0) AS vues, COUNT(*) AS photos
                        FROM images WHERE auteur_id = ? AND statut = 'publiee'", [$authorId]);
    }

    public static function mine(array $user): array
    {
        return Db::all(self::SEL . " WHERE i.auteur_id = ? AND i.statut IN ('en_attente','publiee','moderee')
                        ORDER BY i.date_prevue DESC, i.date_creation DESC", [$user['id']]);
    }
}
