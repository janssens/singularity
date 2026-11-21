<?php
declare(strict_types=1);

final class Users
{
    public const PSEUDO_RE = '/^[A-Za-z0-9_-]{1,25}$/';

    public static function decorate(array $u): array
    {
        $u['nom'] = $u['pseudo'] ?: $u['pseudo_defaut'];
        $u['nb_images'] = (int)Db::val("SELECT COUNT(*) FROM images WHERE auteur_id = ? AND statut IN ('en_attente','publiee','moderee')", [$u['id']]);
        // Visibilité « restreint » : visible par les comptes ayant au moins une image publiée
        $u['a_publie'] = (bool)Db::val("SELECT 1 FROM images WHERE auteur_id = ? AND statut = 'publiee' LIMIT 1", [$u['id']]);
        return $u;
    }

    public static function get(int $id): ?array
    {
        $u = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
        return $u ? self::decorate($u) : null;
    }

    public static function byPseudo(string $pseudo): ?array
    {
        $u = Db::one('SELECT * FROM users WHERE pseudo_lc = ? AND banni = 0', [mb_strtolower($pseudo)]);
        return $u ? self::decorate($u) : null;
    }

    public static function isBanned(string $emailHash): bool
    {
        return (bool)Db::val('SELECT 1 FROM bans WHERE email_hash = ?', [$emailHash]);
    }

    public static function findOrCreate(string $email): array
    {
        $hash = U::emailHash($email);
        $u = Db::one('SELECT * FROM users WHERE email_hash = ?', [$hash]);
        if ($u) return $u;
        // Pseudo par défaut dérivé du hash de l'email
        $len = 8;
        do {
            $p = 'u' . substr(hash('sha256', $hash), 0, $len++);
        } while (Db::val('SELECT 1 FROM users WHERE pseudo_lc = ? OR pseudo_defaut = ?', [$p, $p])
            || Db::val('SELECT 1 FROM pseudo_history WHERE pseudo_lc = ? AND released_at > ?', [$p, time()]));
        Db::q('INSERT INTO users(email_hash, pseudo_defaut, pseudo_lc, created_at) VALUES (?,?,?,?)', [$hash, $p, $p, time()]);
        return Db::one('SELECT * FROM users WHERE email_hash = ?', [$hash]);
    }

    /** Génère un lien de validation de charte (valable 7 jours). */
    public static function charteLink(int $userId): string
    {
        $tok = U::token();
        Db::q('UPDATE users SET charte_token = ?, charte_token_exp = ? WHERE id = ?', [U::hmac($tok, 'charte'), time() + 7 * 86400, $userId]);
        return url('/charte?t=' . $tok);
    }

    public static function byCharteToken(string $tok): ?array
    {
        if ($tok === '') return null;
        return Db::one('SELECT * FROM users WHERE charte_token = ? AND charte_token_exp > ? AND banni = 0', [U::hmac($tok, 'charte'), time()]);
    }

    public static function validateCharte(int $userId): void
    {
        Db::q('UPDATE users SET charte_validee = 1, charte_token = NULL, charte_token_exp = NULL WHERE id = ?', [$userId]);
        Gallery::afterCharte($userId);
    }

    /** @return string|null message d'erreur */
    public static function changePseudo(array $user, string $new): ?string
    {
        $new = trim($new);
        if (!preg_match(self::PSEUDO_RE, $new)) return 'Pseudo invalide : 25 caractères max, lettres, chiffres, tirets et underscores uniquement.';
        $lc = mb_strtolower($new);
        if ($new === $user['nom']) return null;
        if ($lc === $user['pseudo_lc']) {
            U::unlink(Builder::profilePath($user['nom']));
            Db::q('UPDATE users SET pseudo = ? WHERE id = ?', [$new, $user['id']]); // changement de casse
        } else {
            if (Db::val('SELECT 1 FROM users WHERE (pseudo_lc = ? OR pseudo_defaut = ?) AND id != ?', [$lc, $lc, $user['id']])) return 'Ce pseudo est déjà pris.';
            if (Db::val('SELECT 1 FROM pseudo_history WHERE pseudo_lc = ? AND user_id != ? AND released_at > ?', [$lc, $user['id'], time()])) {
                return 'Ce pseudo vient d\'être libéré et reste réservé 48 h.';
            }
            Db::tx(function () use ($user, $new, $lc) {
                Db::q('DELETE FROM pseudo_history WHERE released_at <= ?', [time()]);
                Db::q('INSERT OR REPLACE INTO pseudo_history(pseudo_lc, user_id, released_at) VALUES (?,?,?)', [$user['pseudo_lc'], $user['id'], time() + 48 * 3600]);
                Db::q('DELETE FROM pseudo_history WHERE pseudo_lc = ? AND user_id = ?', [$lc, $user['id']]);
                Db::q('UPDATE users SET pseudo = ?, pseudo_lc = ?, profile_dirty = 1 WHERE id = ?', [$new, $lc, $user['id']]);
            });
            U::unlink(Builder::profilePath($user['nom']));
        }
        Db::q("UPDATE images SET dirty = 1 WHERE auteur_id = ?", [$user['id']]);
        Db::q('UPDATE users SET profile_dirty = 1 WHERE id = ?', [$user['id']]);
        Db::homeDirty();
        return null;
    }

    public static function setVisibility(array $user, string $vis): void
    {
        if (!in_array($vis, Gallery::VISIBILITES, true)) return;
        Db::q('UPDATE users SET visibilite = ?, profile_dirty = 1 WHERE id = ?', [$vis, $user['id']]);
        foreach (Db::all("SELECT id FROM images WHERE auteur_id = ? AND statut = 'publiee' AND visibilite IS NULL", [$user['id']]) as $img) {
            Images::place($img['id'], $vis === 'public');
            Db::q('UPDATE images SET dirty = 1 WHERE id = ?', [$img['id']]);
        }
        Db::homeDirty();
    }

    /** Droit à l'oubli : suppression définitive des images et des données personnelles. */
    public static function deleteAccount(array $user): void
    {
        $imgs = Db::all('SELECT id FROM images WHERE auteur_id = ?', [$user['id']]);
        foreach ($imgs as $img) {
            Images::deleteFiles($img['id']);
            U::unlink(Builder::photoPath($img['id']));
        }
        // Images likées par cet utilisateur : décrémenter les compteurs
        $liked = Db::all('SELECT image_id FROM likes WHERE user_id = ?', [$user['id']]);
        Db::tx(function () use ($user, $liked) {
            foreach ($liked as $l) {
                Db::q('UPDATE images SET likes = MAX(0, likes - 1), dirty = 1 WHERE id = ?', [$l['image_id']]);
            }
            Db::q('DELETE FROM users WHERE id = ?', [$user['id']]); // cascade : images, likes, follows, sessions
            Db::q('DELETE FROM pseudo_history WHERE user_id = ?', [$user['id']]);
        });
        U::unlink(Builder::profilePath($user['nom']));
        Db::q('UPDATE users SET profile_dirty = 1 WHERE id IN (SELECT DISTINCT auteur_id FROM images WHERE dirty = 1)');
        Db::homeDirty();
    }
}
