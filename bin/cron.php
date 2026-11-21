#!/usr/local/bin/php -q
<?php
/**
 * Tâche planifiée (cron cPanel, toutes les 15 minutes) :
 *   - dépile la file FIFO (1 publication / jour / utilisateur)
 *   - exécute les suppressions différées
 *   - régénère les pages statiques modifiées (home uniquement si changement)
 * Usage : php bin/cron.php [--all]   (--all = tout régénérer)
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$lock = fopen(STORAGE . '/cron.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit(0); // une exécution à la fois

$pub = Gallery::publishDue();
$del = Gallery::processDeletions();
$b = Builder::run(in_array('--all', $argv, true));

// Ménage
Db::q('DELETE FROM sessions WHERE expires_at < ?', [time()]);
Db::q('DELETE FROM rate WHERE t < ?', [time() - 86400 * 31]);
Db::q('DELETE FROM pseudo_history WHERE released_at <= ?', [time()]);
Db::q("UPDATE users SET charte_token = NULL WHERE charte_token_exp < ?", [time()]);

$line = sprintf('cron: %d publiée(s), %d supprimée(s), %d page(s) photo, %d profil(s), %d page(s) home', $pub, $del, $b['photos'], $b['profils'], $b['home']);
if ($pub || $del || $b['photos'] || $b['profils'] || $b['home']) logmsg($line);
if (in_array('-v', $argv, true) || in_array('--all', $argv, true)) echo $line, "\n";
