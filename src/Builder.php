<?php
declare(strict_types=1);

/**
 * Génération statique (SSG) des pages vues par les visiteurs anonymes.
 * Les pages statiques ne contiennent que du contenu public ; les visiteurs connectés
 * passent par app.php qui rend les mêmes templates dynamiquement.
 */
final class Builder
{
    public static function photoPath(string $id): string { return PUB . "/photo/$id.html"; }
    public static function profilePath(string $pseudo): string { return PUB . '/@' . $pseudo . '.html'; }
    public static function homePath(int $page): string { return $page === 1 ? PUB . '/index.html' : PUB . "/jours/$page.html"; }

    private static function staticVars(array $vars): array
    {
        return $vars + ['viewer' => null, 'csrf' => '', 'static' => true];
    }

    public static function photo(string $id): void
    {
        $img = Gallery::get($id);
        $ok = $img && $img['statut'] === 'publiee' && $img['vis_eff'] === 'public'
            && !Db::val('SELECT banni FROM users WHERE id = ?', [$img['auteur_id']]);
        if (!$ok) {
            U::unlink(self::photoPath($id));
        } else {
            U::writeFile(self::photoPath($id), View::render('photo', self::staticVars(self::photoVars($img, null))));
        }
        Db::q('UPDATE images SET dirty = 0 WHERE id = ?', [$id]);
    }

    public static function photoVars(array $img, ?array $viewer): array
    {
        return [
            'img' => $img,
            'title' => ($img['titre'] !== '' ? $img['titre'] : 'Sans titre') . ' — @' . $img['auteur'],
            'description' => 'Photo de @' . $img['auteur'] . ' publiée le ' . U::frDate($img['jour_publication']),
            'canonical' => url('/photo/' . $img['id']),
            'og_image' => $img['vis_eff'] === 'public' ? url(Images::url($img['id'], 'hd')) : null,
            'liked' => Gallery::liked($viewer, $img['id']),
            'following' => Gallery::follows($viewer, (int)$img['auteur_id']),
        ];
    }

    public static function profile(int $userId): void
    {
        $u = Users::get($userId);
        if ($u && !$u['banni']) {
            U::writeFile(self::profilePath($u['nom']), View::render('profile', self::staticVars(self::profileVars($u, null))));
        }
        Db::q('UPDATE users SET profile_dirty = 0 WHERE id = ?', [$userId]);
    }

    public static function profileVars(array $author, ?array $viewer): array
    {
        return [
            'author' => $author,
            'images' => Gallery::profile($author, $viewer),
            'stats' => Gallery::stats((int)$author['id']),
            'following' => Gallery::follows($viewer, (int)$author['id']),
            'title' => '@' . $author['nom'],
            'canonical' => url('/@' . $author['nom']),
        ];
    }

    public static function home(): int
    {
        $page = 1;
        do {
            $data = Gallery::home(null, $page);
            if (!$data['days'] && $page > 1) break;
            U::writeFile(self::homePath($page), View::render('home', self::staticVars(self::homeVars($data, $page, false))));
            $page++;
        } while ($data['more']);
        // Supprime les pages d'archive devenues inutiles
        for ($p = $page; is_file(self::homePath($p)); $p++) U::unlink(self::homePath($p));
        Db::meta('home_dirty', '0');
        return $page - 1;
    }

    public static function homeVars(array $data, int $page, bool $abonnements): array
    {
        $prefix = $abonnements ? '/abonnements' : '';
        return [
            'days' => $data['days'],
            'page' => $page,
            'abonnements' => $abonnements,
            'next' => $data['more'] ? $prefix . '/jours/' . ($page + 1) : null,
            'prev' => $page > 1 ? ($page === 2 ? ($prefix ?: '/') : $prefix . '/jours/' . ($page - 1)) : null,
            'canonical' => url($page === 1 ? '/' : "/jours/$page"),
        ];
    }

    /** Lot de reconstruction : uniquement ce qui a changé. */
    public static function run(bool $all = false): array
    {
        if ($all) {
            Db::q("UPDATE images SET dirty = 1 WHERE statut = 'publiee'");
            Db::q('UPDATE users SET profile_dirty = 1');
            Db::homeDirty();
        }
        $stats = ['photos' => 0, 'profils' => 0, 'home' => 0];
        foreach (Db::all('SELECT id FROM images WHERE dirty = 1') as $r) { self::photo($r['id']); $stats['photos']++; }
        foreach (Db::all('SELECT id FROM users WHERE profile_dirty = 1 AND banni = 0') as $r) { self::profile((int)$r['id']); $stats['profils']++; }
        if (Db::meta('home_dirty') !== '0') $stats['home'] = self::home();
        return $stats;
    }
}
