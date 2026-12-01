<?php
/**
 * Contrôleur frontal : pages dynamiques (visiteurs connectés), API, médias restreints.
 * Les visiteurs anonymes reçoivent directement les fichiers HTML statiques (cf. .htaccess) ;
 * s'il manque un fichier statique, il est rendu ici à la volée.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = '/' . trim($path, '/');
$path = preg_replace('#(^/index|\.html)$#', '', $path) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('Vary: Cookie');

function safeReturn(?string $r): string
{
    $r = (string)$r;
    return (str_starts_with($r, '/') && !str_starts_with($r, '//') && !str_starts_with($r, '/api/')) ? $r : '/';
}

function backPath(): string
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $p = parse_url($ref);
    if (!$p || ($p['host'] ?? '') !== parse_url(cfg('base_url'), PHP_URL_HOST)) return '/';
    return safeReturn(($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : ''));
}

function needUser(): array
{
    $u = Auth::user();
    if (!$u) {
        if (U::wantsJson()) U::json(['error' => 'auth', 'login' => '/connexion'], 401);
        U::redirect('/connexion?r=' . rawurlencode(backPath()));
    }
    return $u;
}

function notFound(): never
{
    View::message('Introuvable', 'Cette page n\'existe pas ou n\'est pas visible.', 404, '/', 'Retour à l\'accueil');
}

/** Page « Publier » : jours passés libres + libellé du choix par défaut (aujourd'hui, ou la file). */
function uploadVars(?array $u): array
{
    if (!$u) return [[], "Aujourd'hui (par défaut)"];
    $dates = Gallery::freeDates($u);
    $last = Db::val('SELECT MAX(date_prevue) FROM images WHERE auteur_id = ?', [$u['id']]);
    $defaut = ($last && $last >= U::today())
        ? 'En file (par défaut) : publication prévue le ' . U::frDate(U::addDays($last, 1))
        : "Aujourd'hui (par défaut)";
    return [$dates, $defaut];
}

$FLASH = [
    'pseudo' => 'Pseudo modifié.', 'vis' => 'Visibilité enregistrée.', 'del' => 'Demande de suppression enregistrée.',
    'q' => 'Photo retirée de la file d\'attente.', 'pub' => 'Photo publiée !', 'file' => 'Photo ajoutée à votre file d\'attente.',
    'annul' => 'Suppression annulée.', 'charte' => 'Charte validée.',
];

// ---------------------------------------------------------------- médias restreints / en attente
if (preg_match('#^/media/([A-Za-z0-9]+)_(hd|th)\.webp$#', $path, $m)) {
    $img = Gallery::get($m[1]);
    if (!$img || !Gallery::canView($img, Auth::user())) { http_response_code(404); exit; }
    Images::serve($m[1], $m[2]);
}

// ---------------------------------------------------------------- compteur de vues (pixel)
if (preg_match('#^/v/([A-Za-z0-9]+)\.gif$#', $path, $m)) {
    Gallery::view($m[1], Auth::user());
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, max-age=0');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

// ---------------------------------------------------------------- home & abonnements
if (preg_match('#^(/abonnements)?(?:/jours/(\d+))?$#', $path === '/' ? '' : $path, $m)) {
    $abo = !empty($m[1]);
    $page = max(1, (int)($m[2] ?? 1));
    $viewer = Auth::user();
    if ($abo && !$viewer) U::redirect('/connexion?r=/abonnements');
    $data = Gallery::home($viewer, $page, $abo);
    if (!$data['days'] && $page > 1) notFound();
    View::out('home', Builder::homeVars($data, $page, $abo) + ['title' => $abo ? 'Abonnements' : cfg('site_name')]);
}

// ---------------------------------------------------------------- photo
if (preg_match('#^/photo/([A-Za-z0-9]+)(?:/(suivante|precedente))?$#', $path, $m)) {
    $viewer = Auth::user();
    $img = Gallery::get($m[1]);
    if (!$img || !Gallery::canView($img, $viewer)) notFound();
    if (!empty($m[2])) {
        if ($img['statut'] !== 'publiee') U::redirect('/photo/' . $img['id']);
        $to = Gallery::neighbor($img, $m[2] === 'suivante' ? 1 : -1, $viewer);
        U::redirect($to ? '/photo/' . $to : '/', 302);
    }
    View::out('photo', Builder::photoVars($img, $viewer));
}

// ---------------------------------------------------------------- profil
if (preg_match('#^/@([A-Za-z0-9_-]{1,25})$#', $path, $m)) {
    $author = Users::byPseudo($m[1]);
    if (!$author) notFound();
    if ($author['nom'] !== $m[1]) U::redirect('/@' . $author['nom'], 301);
    View::out('profile', Builder::profileVars($author, Auth::user()));
}

// ---------------------------------------------------------------- connexion
if ($path === '/connexion') {
    if (Auth::user() && $method === 'GET') U::redirect(safeReturn($_GET['r'] ?? '/compte'));
    $r = safeReturn($_POST['r'] ?? $_GET['r'] ?? '/');
    if ($method === 'POST') {
        Auth::checkPost(false);
        $email = trim((string)($_POST['email'] ?? ''));
        if (isset($_POST['code'])) {
            $res = Auth::verifyCode($email, (string)$_POST['code']);
            if (is_int($res)) {
                Auth::login($res);
                U::redirect($r === '/' ? '/compte' : $r);
            }
            View::out('login', ['title' => 'Connexion', 'email' => $email, 'r' => $r, 'error' => $res]);
        }
        if (!Auth::sendCode($email)) View::out('login', ['title' => 'Connexion', 'r' => $r, 'error' => 'Adresse email invalide.']);
        View::out('login', ['title' => 'Connexion', 'email' => $email, 'r' => $r]);
    }
    View::out('login', ['title' => 'Connexion', 'r' => $r]);
}

if ($path === '/deconnexion') {
    Auth::checkPost();
    Auth::logout();
    U::redirect('/');
}

// ---------------------------------------------------------------- charte
if ($path === '/charte') {
    $tok = (string)($_POST['t'] ?? $_GET['t'] ?? '');
    $tokUser = $tok !== '' ? Users::byCharteToken($tok) : null;
    if ($method === 'POST') {
        Auth::checkPost(!$tokUser);
        if (empty($_POST['ok'])) View::message('Charte', 'Vous devez cocher la case pour valider la charte.', 400, '/charte' . ($tok ? '?t=' . rawurlencode($tok) : ''), 'Retour');
        $uid = $tokUser ? (int)$tokUser['id'] : (int)(Auth::user()['id'] ?? 0);
        if (!$uid) View::message('Lien expiré', 'Ce lien n\'est plus valide. Connectez-vous pour valider la charte.', 400, '/connexion?r=/charte', 'Connexion');
        Users::validateCharte($uid);
        if (!Auth::user()) Auth::login($uid);
        View::out('charte', ['title' => 'Charte', 'done' => true]);
    }
    if ($tok !== '' && !$tokUser) View::message('Lien expiré', 'Ce lien n\'est plus valide. Connectez-vous pour valider la charte.', 400, '/connexion?r=/charte', 'Connexion');
    $v = Auth::user();
    View::out('charte', ['title' => 'Charte', 'token' => $tokUser ? $tok : null, 'done' => $v && $v['charte_validee'] && !$tokUser]);
}

// ---------------------------------------------------------------- compte
if ($path === '/compte') {
    $u = needUser();
    View::out('account', ['title' => 'Mon compte', 'images' => Gallery::mine($u),
        'flash' => $FLASH[$_GET['ok'] ?? ''] ?? null, 'error' => isset($_GET['err']) ? mb_substr((string)$_GET['err'], 0, 200) : null]);
}

if ($path === '/compte/pseudo') {
    Auth::checkPost();
    $u = needUser();
    $err = Users::changePseudo($u, (string)($_POST['pseudo'] ?? ''));
    U::redirect('/compte?' . ($err ? 'err=' . rawurlencode($err) : 'ok=pseudo'));
}

if ($path === '/compte/visibilite') {
    Auth::checkPost();
    Users::setVisibility(needUser(), (string)($_POST['visibilite'] ?? ''));
    U::redirect('/compte?ok=vis');
}

if ($path === '/compte/photo') {
    Auth::checkPost();
    $u = needUser();
    $id = (string)($_POST['id'] ?? '');
    switch ($_POST['do'] ?? '') {
        case 'supprimer':
            $msg = Gallery::delete($u, $id);
            U::redirect('/compte?ok=' . (str_contains($msg, 'file') ? 'q' : 'del'));
        case 'annuler':
            Gallery::cancelDelete($u, $id);
            U::redirect('/compte?ok=annul');
        default:
            Gallery::setVisibility($u, $id, (string)($_POST['visibilite'] ?? ''));
            U::redirect('/compte?ok=vis');
    }
}

if ($path === '/compte/supprimer') {
    Auth::checkPost();
    $u = needUser();
    if (trim((string)($_POST['confirm'] ?? '')) !== $u['nom']) U::redirect('/compte?err=' . rawurlencode('Confirmation incorrecte.'));
    Auth::logout();
    Users::deleteAccount($u);
    View::message('Compte supprimé', 'Votre compte, vos images et vos données ont été définitivement supprimés.', 200, '/', 'Accueil');
}

// ---------------------------------------------------------------- publication (PWA)
if ($path === '/publier') {
    [$dates, $dateDefaut] = uploadVars(Auth::user());
    View::out('upload', ['title' => 'Publier', 'flash' => $FLASH[$_GET['ok'] ?? ''] ?? null, 'dates' => $dates, 'dateDefaut' => $dateDefaut]);
}

if ($path === '/api/upload') {
    Auth::checkPost();
    $u = needUser();
    $f = $_FILES['photo'] ?? null;
    $err = null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = $f['error'] ?? UPLOAD_ERR_NO_FILE;
        $err = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Image trop lourde (5 Mo maximum).' : 'Aucun fichier reçu.';
    }
    $res = $err ?? Gallery::submit($u, (string)file_get_contents($f['tmp_name']), (string)($_POST['titre'] ?? ''), (string)($_POST['jour'] ?? ''));
    if (is_string($res)) {
        if (U::wantsJson()) U::json(['error' => $res], 422);
        [$dDates, $dDefaut] = uploadVars($u);
        View::out('upload', ['title' => 'Publier', 'error' => $res, 'dates' => $dDates, 'dateDefaut' => $dDefaut], 422);
    }
    $published = $res['statut'] === 'publiee';
    $retro = $published && $res['jour_publication'] && $res['jour_publication'] < U::today();
    $msg = match (true) {
        $retro => 'Photo publiée pour le ' . U::frDate($res['jour_publication']) . ' !',
        $published => 'Photo publiée !',
        !$u['charte_validee'] => 'Photo reçue : elle sera publiée après validation de la charte puis vérification par l\'équipe.',
        (bool)$res['a_moderer'] => 'Photo reçue : elle sera publiée après vérification par l\'équipe.',
        default => 'Photo ajoutée à votre file : publication prévue le ' . U::frDate($res['date_prevue']) . '.',
    };
    if (U::wantsJson()) U::json(['ok' => true, 'id' => $res['id'], 'statut' => $res['statut'], 'message' => $msg]);
    View::out('upload', ['title' => 'Publier', 'flash' => $msg]);
}

// ---------------------------------------------------------------- interactions
if ($path === '/api/like') {
    $u = Auth::user();
    if (!$u) needUser();
    Auth::checkPost();
    $img = Gallery::get((string)($_POST['id'] ?? ''));
    if (!$img || $img['statut'] !== 'publiee' || !Gallery::canView($img, $u)) notFound();
    $on = isset($_POST['on']) ? (bool)$_POST['on'] : null;
    $res = Gallery::like($u, $img, $on);
    if (U::wantsJson()) U::json($res);
    U::redirect(backPath());
}

if ($path === '/api/follow') {
    $u = Auth::user();
    if (!$u) needUser();
    Auth::checkPost();
    $aid = (int)($_POST['author'] ?? 0);
    $a = Users::get($aid);
    if (!$a || $a['banni']) notFound();
    $on = Gallery::follow($u, $aid, isset($_POST['on']) ? (bool)$_POST['on'] : null);
    if (U::wantsJson()) U::json(['following' => $on]);
    U::redirect(backPath());
}

if ($path === '/api/report') {
    $u = Auth::user();
    Auth::checkPost((bool)$u);
    $img = Gallery::get((string)($_POST['id'] ?? ''));
    if (!$img || $img['statut'] !== 'publiee') notFound();
    $ok = Gallery::report($img, $u, trim((string)($_POST['motif'] ?? '')));
    View::message('Signalement', $ok ? 'Merci, le signalement a été transmis à l\'équipe de modération.' : 'Signalement déjà transmis.', 200, '/photo/' . $img['id'], 'Retour à la photo');
}

// ---------------------------------------------------------------- administration (liens signés reçus par email)
if ($path === '/admin' || $path === '/admin/apercu') {
    $in = $method === 'POST' ? $_POST : $_GET;
    $a = (string)($in['a'] ?? ''); $i = (string)($in['i'] ?? ''); $k = (string)($in['k'] ?? ''); $s = (string)($in['s'] ?? '');
    if (!in_array($a, ['accepter', 'bannir'], true) || !in_array($k, ['premiere', 'signalement'], true)
        || !hash_equals(Gallery::adminSig($a, $i, $k), $s)) {
        View::message('Lien invalide', 'Ce lien de modération est invalide.', 403);
    }
    if ($path === '/admin/apercu') Images::serve($i, 'hd');
    if ($method === 'POST') {
        Auth::checkPost(false);
        View::message('Modération', Gallery::adminDo($a, $i, $k));
    }
    // GET : page de confirmation (les scanners d'emails ne déclenchent pas l'action)
    header('X-Robots-Tag: noindex');
    View::out('admin', ['title' => 'Modération', 'img' => Gallery::get($i), 'a' => $a, 'k' => $k, 's' => $s]);
}

notFound();
