#!/usr/local/bin/php -q
<?php
/**
 * Réception des photos par email.
 * cPanel > Redirecteurs > Ajouter un redirecteur : photo@domaine → « Diriger vers un programme » :
 *     singularite/bin/mail-in.php
 * Le message brut arrive sur l'entrée standard. Il n'est jamais conservé (RGPD).
 * Toujours sortir avec le code 0 (sinon Exim renvoie un message d'erreur à l'expéditeur).
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    logmsg('mail-in: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    exit(0);
});

$raw = stream_get_contents(STDIN, 30 * 1024 * 1024);
if (!$raw) exit(0);
$mail = Mime::parse($raw);
unset($raw);

$from = $mail['from'];
// Pas de réponse aux messages automatiques (évite les boucles)
if ($mail['auto'] !== '' && strtolower($mail['auto']) !== 'no') exit(0);
if (!U::validEmail($from)) { logmsg('mail-in: expéditeur invalide'); exit(0); }
if (strcasecmp($from, cfg('inbox_address')) === 0 || strcasecmp($from, preg_replace('/.*<|>.*/', '', cfg('mail_from'))) === 0) exit(0);

// Vérification de l'authenticité du domaine expéditeur (SPF / DKIM / DMARC ajoutés par le serveur de réception)
if (preg_match('/\b(spf|dkim|dmarc)=(fail|permerror)\b|^\s*fail\b/i', $mail['auth'])) {
    logmsg('mail-in: authentification du domaine expéditeur en échec, message ignoré');
    exit(0);
}

$hash = U::emailHash($from);
if (Users::isBanned($hash)) exit(0);
if (!U::rate('mailin|' . $hash, 20, 86400)) exit(0);

$site = cfg('site_name');
$images = array_values(array_filter($mail['images'], fn($d) => strlen($d) >= 10 * 1024)); // ignore logos de signature
if (!$images) {
    Mailer::send($from, "$site — aucune image reçue",
        "Nous n'avons trouvé aucune image JPEG dans votre message.\nJoignez une photo JPEG (5 Mo maximum) ; le sujet du mail devient son titre.\n");
    exit(0);
}

$user = Users::findOrCreate($from);
$user = Users::get((int)$user['id']);
$report = [];
foreach (array_slice($images, 0, 5) as $n => $data) {
    $res = Gallery::submit($user, $data, $mail['subject']);
    $label = count($images) > 1 ? 'Image ' . ($n + 1) . ' : ' : 'Photo ';
    if (is_string($res)) {
        $report[] = $label . 'refusée — ' . $res;
    } elseif ($res['statut'] === 'publiee') {
        $report[] = $label . 'publiée — ' . url('/photo/' . $res['id']);
    } elseif (!$user['charte_validee'] || $res['a_moderer']) {
        $report[] = $label . 'reçue, en attente de validation.';
    } else {
        $report[] = $label . 'ajoutée à votre file, publication prévue le ' . U::frDate($res['date_prevue']) . '.';
    }
}

$txt = "Bonjour,\n\n" . implode("\n", $report) . "\n";
if (!$user['charte_validee']) {
    $txt .= "\nPour que votre photo soit publiée, validez la charte de $site (lien valable 7 jours) :\n"
        . Users::charteLink((int)$user['id']) . "\n\n"
        . "Votre première photo sera ensuite vérifiée par l'équipe avant publication.\n";
}
$txt .= "\nVotre profil : " . url('/@' . $user['nom']) . "\nGérer votre compte : " . url('/connexion') . "\n";
Mailer::send($from, "$site — " . ($user['charte_validee'] ? 'photo reçue' : 'validez la charte'), $txt);
exit(0);
