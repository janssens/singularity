#!/usr/local/bin/php -q
<?php
/**
 * Installation / vérification : php bin/install.php
 * Vérifie l'environnement, crée la base, génère les icônes PWA et les pages statiques.
 */
declare(strict_types=1);

$ok = true;
$check = function (string $label, bool $cond, string $hint = '') use (&$ok) {
    echo ($cond ? '  [ok] ' : '  [!!] ') . $label . ($cond || !$hint ? '' : " — $hint") . "\n";
    if (!$cond) $ok = false;
};

echo "Singularité — vérification de l'environnement\n";
$check('PHP >= 8.1 (' . PHP_VERSION . ')', PHP_VERSION_ID >= 80100, 'cPanel > Sélecteur PHP');
$check('pdo_sqlite', extension_loaded('pdo_sqlite'));
$check('gd', extension_loaded('gd'));
$check('gd avec WebP', function_exists('imagewebp'));
$check('mbstring', extension_loaded('mbstring'));
$check('iconv', extension_loaded('iconv'));
echo '  [' . (function_exists('exif_read_data') ? 'ok' : '--') . "] exif (optionnel : orientation des photos de smartphone)\n";

$root = dirname(__DIR__);
$cfgFile = getenv('SINGULARITE_CONFIG') ?: "$root/config.php";
$check("configuration présente ($cfgFile)", is_file($cfgFile), 'cp config.example.php config.php');
if (!$ok) exit(1);

require "$root/src/bootstrap.php";
$check('secret configuré', cfg('secret') !== 'CHANGE-ME' && strlen(cfg('secret')) >= 32, "php -r 'echo bin2hex(random_bytes(32));'");
$check('base_url en https', str_starts_with(cfg('base_url'), 'https://'));

foreach (['storage', 'storage/originals', 'storage/private', 'storage/logs', 'public/media', 'public/photo', 'public/jours'] as $d) {
    if (!is_dir("$root/$d")) mkdir("$root/$d", 0755, true);
    $check("$d inscriptible", is_writable("$root/$d"));
}
$check('public inscriptible (pages statiques)', is_writable("$root/public"));

Db::pdo()->exec(file_get_contents("$root/schema.sql"));
echo "  [ok] base SQLite : storage/singularite.sqlite\n";

// Icônes PWA
foreach ([192, 512] as $s) {
    $f = "$root/public/pwa/icon-$s.png";
    if (is_file($f)) continue;
    $im = imagecreatetruecolor($s, $s);
    imagefill($im, 0, 0, imagecolorallocate($im, 0, 0, 0));
    $w = imagecolorallocate($im, 255, 255, 255);
    imagefilledellipse($im, intdiv($s, 2), intdiv($s, 2), (int)($s * 0.16), (int)($s * 0.16), $w);
    imagepng($im, $f);
    imagedestroy($im);
}
echo "  [ok] icônes PWA\n";

$b = Builder::run(true);
echo "  [ok] pages statiques : {$b['home']} page(s) home, {$b['photos']} photo(s), {$b['profils']} profil(s)\n\n";

$php = PHP_BINARY ?: '/usr/local/bin/php';
echo "À configurer dans cPanel :\n";
echo "  1. Tâches Cron (toutes les 15 minutes) :\n     */15 * * * * $php $root/bin/cron.php >/dev/null 2>&1\n";
echo "  2. Redirecteur email : " . cfg('inbox_address') . " → Diriger vers un programme :\n     " . preg_replace('#^' . preg_quote(getenv('HOME') ?: '', '#') . '/#', '', $root) . "/bin/mail-in.php\n";
echo "  3. Domaine : racine du document = $root/public\n";
echo $ok ? "\nInstallation OK.\n" : "\nCorrigez les points [!!] ci-dessus.\n";
