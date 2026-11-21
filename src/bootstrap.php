<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('PUB', ROOT . '/public');
define('STORAGE', ROOT . '/storage');

// Fichier de configuration : config.php, ou chemin donné par la variable d'environnement SINGULARITE_CONFIG (Docker)
define('CONFIG_FILE', $_SERVER['SINGULARITE_CONFIG'] ?? (getenv('SINGULARITE_CONFIG') ?: ROOT . '/config.php'));
if (!is_file(CONFIG_FILE)) {
    http_response_code(500);
    exit("config.php manquant : copiez config.example.php en config.php.\n");
}
$GLOBALS['CFG'] = require CONFIG_FILE;
date_default_timezone_set(cfg('timezone'));
mb_internal_encoding('UTF-8');

require __DIR__ . '/Util.php';
require __DIR__ . '/Db.php';
require __DIR__ . '/View.php';
require __DIR__ . '/Mailer.php';
require __DIR__ . '/Mime.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/Users.php';
require __DIR__ . '/Images.php';
require __DIR__ . '/Gallery.php';
require __DIR__ . '/Builder.php';

function cfg(string $key, $default = null)
{
    $v = $GLOBALS['CFG'];
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

function logmsg(string $msg): void
{
    @file_put_contents(STORAGE . '/logs/app.log', date('c') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

set_exception_handler(function (Throwable $e) {
    logmsg('EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . "\n");
        exit(1);
    }
    http_response_code(500);
    echo View::render('message', ['title' => 'Erreur', 'message' => 'Une erreur est survenue. Réessayez plus tard.']);
});
