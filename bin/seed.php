#!/usr/local/bin/php -q
<?php
/**
 * Données de démonstration (DÉVELOPPEMENT UNIQUEMENT).
 *   php bin/seed.php --reset
 * Efface TOUTES les données (base, images, pages générées) puis crée :
 *   9 comptes, 20 photos publiées sur 5 jours, 2 photos en file d'attente,
 *   des abonnements (dont des réciproques), des likes et des vues.
 * Les images sont des paysages abstraits générés avec GD.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

if (!in_array('--reset', $argv, true)) {
    fwrite(STDERR, "Ce script efface toutes les données. Relancez avec --reset pour confirmer.\n");
    exit(1);
}
if (cfg('check_mx', true) && !cfg('mail_debug') && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "Configuration de production détectée : refus. (--force pour passer outre)\n");
    exit(1);
}

mt_srand(42);

// ------------------------------------------------------------------ remise à zéro
foreach (['likes', 'follows', 'views', 'sessions', 'images', 'pseudo_history', 'bans', 'rate', 'users'] as $t) Db::q("DELETE FROM $t");
Db::q("DELETE FROM sqlite_sequence WHERE name = 'users'");
$globs = [STORAGE . '/originals/*.jpg', STORAGE . '/private/*.webp', PUB . '/media/*.webp', PUB . '/photo/*.html', PUB . '/@*.html', PUB . '/jours/*.html'];
foreach ($globs as $g) foreach (glob($g) ?: [] as $f) unlink($f);
echo "Base et fichiers remis à zéro.\n";

// ------------------------------------------------------------------ comptes
$accounts = [
    // pseudo   visibilité du compte
    'lea'   => 'public',
    'hugo'  => 'public',
    'maya'  => 'public',
    'noe'   => 'restreint',
    'iris'  => 'public',
    'sacha' => 'prive',
    'elio'  => 'public',
    'jade'  => 'public',
    'zoe'   => 'public',     // compte sans image : ne voit ni le restreint ni le privé
];
$uid = [];
foreach ($accounts as $pseudo => $vis) {
    $u = Users::findOrCreate("$pseudo@exemple.test");
    Db::q('UPDATE users SET pseudo = ?, pseudo_lc = ?, charte_validee = 1, approuve = 1, visibilite = ?, created_at = ? WHERE id = ?',
        [ucfirst($pseudo), $pseudo, $vis, time() - 86400 * 10, $u['id']]);
    $uid[$pseudo] = (int)$u['id'];
}

// Abonnements : sacha ↔ lea et sacha ↔ iris sont réciproques (accès au privé de sacha)
$follows = [
    'lea' => ['sacha', 'hugo', 'maya'], 'sacha' => ['lea', 'iris'], 'iris' => ['sacha', 'elio'],
    'hugo' => ['lea', 'noe'], 'maya' => ['lea', 'jade'], 'noe' => ['maya'], 'elio' => ['iris'],
    'jade' => ['lea', 'hugo', 'maya', 'noe', 'iris', 'sacha', 'elio'], 'zoe' => ['lea', 'sacha'],
];
foreach ($follows as $a => $list) foreach ($list as $b) {
    Db::q('INSERT INTO follows(follower_id, followee_id, created_at) VALUES (?,?,?)', [$uid[$a], $uid[$b], time()]);
}

// ------------------------------------------------------------------ générateur d'images
function lerp(array $a, array $b, float $t): array
{
    return [(int)($a[0] + ($b[0] - $a[0]) * $t), (int)($a[1] + ($b[1] - $a[1]) * $t), (int)($a[2] + ($b[2] - $a[2]) * $t)];
}

function hex(string $h): array
{
    return [hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2))];
}

function paysage(int $w, int $h, array $p): string
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    [$top, $bottom, $sun, $far, $near] = array_map('hex', $p['c']);

    // Ciel en dégradé
    for ($y = 0; $y < $h; $y++) {
        $c = lerp($top, $bottom, $y / $h);
        imageline($im, 0, $y, $w, $y, imagecolorallocate($im, ...$c));
    }
    // Étoiles
    if (!empty($p['etoiles'])) {
        for ($i = 0; $i < ($w * $h) / 4000; $i++) {
            $a = mt_rand(20, 90);
            imagesetpixel($im, mt_rand(0, $w), mt_rand(0, (int)($h * .6)), imagecolorallocatealpha($im, 255, 255, 255, $a));
        }
    }
    // Astre avec halo
    $sx = (int)($w * mt_rand(20, 80) / 100);
    $sy = (int)($h * mt_rand(25, 50) / 100);
    $r = (int)(min($w, $h) * mt_rand(8, 16) / 100);
    for ($k = 6; $k >= 1; $k--) {
        $d = (int)($r * 2 + $k * $r / 1.5);
        imagefilledellipse($im, $sx, $sy, $d, $d, imagecolorallocatealpha($im, ...[...$sun, 112]));
    }
    imagefilledellipse($im, $sx, $sy, $r * 2, $r * 2, imagecolorallocate($im, ...$sun));

    // Couches de relief, du plus lointain au plus proche
    $layers = mt_rand(3, 5);
    for ($l = 0; $l < $layers; $l++) {
        $t = $layers > 1 ? $l / ($layers - 1) : 1;
        $c = lerp($far, $near, $t);
        $base = $h * (0.55 + 0.35 * $t) - mt_rand(0, (int)($h * .08));
        $amp = $h * (0.04 + 0.10 * (1 - $t)) * ($p['relief'] ?? 1);
        $f1 = mt_rand(10, 30) / 10; $f2 = mt_rand(30, 90) / 10; $ph = mt_rand(0, 628) / 100;
        $pts = [0, $h];
        for ($x = 0; $x <= $w; $x += 8) {
            $y = $base - $amp * (sin($x / $w * M_PI * $f1 + $ph) + 0.35 * sin($x / $w * M_PI * $f2 + $ph * 2)) - mt_rand(0, 3);
            array_push($pts, $x, (int)$y);
        }
        array_push($pts, $w, $h);
        imagefilledpolygon($im, $pts, imagecolorallocate($im, ...$c));
    }
    // Grain léger
    for ($i = 0; $i < ($w * $h) / 60; $i++) {
        $g = mt_rand(0, 1) ? 255 : 0;
        imagesetpixel($im, mt_rand(0, $w - 1), mt_rand(0, $h - 1), imagecolorallocatealpha($im, $g, $g, $g, 118));
    }
    ob_start();
    imagejpeg($im, null, 88);
    imagedestroy($im);
    return (string)ob_get_clean();
}

$palettes = [
    ['c' => ['#0b1d3a', '#f5a76c', '#fff1c9', '#6d5a8a', '#1b1430']],                       // aube violette
    ['c' => ['#04070f', '#1d2d52', '#f4f1e8', '#2a3a5e', '#05070d'], 'etoiles' => true],      // nuit de lune
    ['c' => ['#8fd3ff', '#e8f6ff', '#ffffff', '#7fa8a0', '#24463d'], 'relief' => .6],          // matin clair
    ['c' => ['#ff7e5f', '#feb47b', '#fff3b0', '#b0546a', '#3d1530']],                         // couchant corail
    ['c' => ['#1a2a6c', '#fdbb2d', '#fff8e1', '#b21f1f', '#2b0a0a'], 'relief' => 1.3],         // feu
    ['c' => ['#dfe9f3', '#ffffff', '#f7d9a8', '#a7b4c2', '#4b5868'], 'relief' => .8],          // brume
    ['c' => ['#0f2027', '#2c5364', '#c9f2ff', '#203a43', '#0a1418'], 'etoiles' => true],      // bleu profond
    ['c' => ['#f8cdda', '#1d2b64', '#fffbe6', '#8e7dbe', '#2a1f4a']],                         // rose & indigo
    ['c' => ['#134e5e', '#71b280', '#f9ffe0', '#3c7a5a', '#0e2a22'], 'relief' => 1.2],         // vallée
    ['c' => ['#2b1055', '#d53369', '#ffe29a', '#5e2a6e', '#160627'], 'etoiles' => true],      // aurore magenta
];
$formats = [[1800, 1200], [1200, 1800], [1500, 1500], [2000, 1125], [1800, 1200], [1350, 1800]];
$titres = [
    'Le jour se lève sur les crêtes', 'Silence bleu', 'Ce que la brume promet', 'Lune basse', 'Horizon en sourdine',
    'Après la pluie', 'La montagne respire', 'Feu doux du soir', 'Rose des confins', 'Vallée intérieure',
    'Les heures claires', 'Une lumière pour personne', 'Nocturne', 'Dernier rayon', 'Respiration',
    'Aube magenta', 'Le monde à l’envers', 'Collines de sucre', 'L’autre rive', 'Tout recommence',
    'Promesse de demain', 'Ce qui vient',
];

// ------------------------------------------------------------------ publications : 4 par jour sur 5 jours
$planning = [
    4 => ['lea', 'hugo', 'maya', 'noe'],
    3 => ['lea', 'iris', 'sacha', 'elio'],
    2 => ['hugo', 'maya', 'jade', 'noe'],
    1 => ['lea', 'iris', 'sacha', 'hugo'],
    0 => ['maya', 'elio', 'jade', 'lea'],
];
// Visibilités forcées sur certaines images (sinon : celle du compte)
$overrides = ['3:lea' => 'prive', '2:maya' => 'restreint', '1:hugo' => 'restreint'];

$n = 0;
$ids = [];
foreach ($planning as $ago => $authors) {
    $day = U::addDays(U::today(), -$ago);
    foreach ($authors as $a) {
        $fmt = $formats[$n % count($formats)];
        $jpeg = paysage($fmt[0], $fmt[1], $palettes[$n % count($palettes)]);
        $id = U::rid(10);
        $dims = Images::process($id, $jpeg);
        $ts = strtotime("$day " . mt_rand(7, 21) . ':' . str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
        if ($ts > time()) $ts = time() - mt_rand(60, 3600);
        Db::q("INSERT INTO images(id, auteur_id, titre, width, height, tw, th, date_creation, date_prevue, date_publication, jour_publication, statut, visibilite)
               VALUES (?,?,?,?,?,?,?,?,?,?,?, 'publiee', ?)",
            [$id, $uid[$a], $titres[$n], $dims['width'], $dims['height'], $dims['tw'], $dims['th'], $ts - 600, $day, $ts, $day, $overrides["$ago:$a"] ?? null]);
        $img = Gallery::get($id);
        Images::place($id, $img['vis_eff'] === 'public');
        $ids[] = $id;
        printf("  %s  %-6s %-10s %s\n", $day, $a, $img['vis_eff'], $titres[$n]);
        $n++;
    }
}

// File d'attente : deux photos programmées demain
foreach (['lea', 'hugo'] as $a) {
    $fmt = $formats[$n % count($formats)];
    $id = U::rid(10);
    $dims = Images::process($id, paysage($fmt[0], $fmt[1], $palettes[$n % count($palettes)]));
    Db::q("INSERT INTO images(id, auteur_id, titre, width, height, tw, th, date_creation, date_prevue) VALUES (?,?,?,?,?,?,?,?,?)",
        [$id, $uid[$a], $titres[$n], $dims['width'], $dims['height'], $dims['tw'], $dims['th'], time(), U::addDays(U::today(), 1)]);
    printf("  %s  %-6s en attente %s\n", U::addDays(U::today(), 1), $a, $titres[$n]);
    $n++;
}

// ------------------------------------------------------------------ likes et vues
$users = array_values($uid);
foreach ($ids as $id) {
    $img = Db::one('SELECT auteur_id FROM images WHERE id = ?', [$id]);
    $p = mt_rand(10, 80);
    foreach ($users as $u) {
        if ($u !== (int)$img['auteur_id'] && mt_rand(0, 99) < $p) {
            Db::q('INSERT INTO likes(user_id, image_id, created_at) VALUES (?,?,?)', [$u, $id, time()]);
        }
    }
    $likes = (int)Db::val('SELECT COUNT(*) FROM likes WHERE image_id = ?', [$id]);
    Db::q('UPDATE images SET likes = ?, vues = ? WHERE id = ?', [$likes, $likes * mt_rand(4, 12) + mt_rand(3, 60), $id]);
}

$b = Builder::run(true);
echo "\n{$n} images, " . count($uid) . " comptes. Pages : {$b['home']} home, {$b['photos']} photos, {$b['profils']} profils.\n";
echo "Connexion : <pseudo>@exemple.test (code dans MailHog), ex. lea@exemple.test, sacha@exemple.test, zoe@exemple.test\n";
