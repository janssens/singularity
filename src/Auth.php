<?php
declare(strict_types=1);

final class Auth
{
    public const COOKIE = 'sg';
    private static $user = false;
    private static ?string $csrf = null;

    public static function user(): ?array
    {
        if (self::$user !== false) return self::$user;
        self::$user = null;
        $tok = $_COOKIE[self::COOKIE] ?? '';
        if ($tok === '' || strlen($tok) > 100) return null;
        $row = Db::one(
            'SELECT u.*, s.csrf AS _csrf FROM sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = ? AND s.expires_at > ? AND u.banni = 0',
            [U::hmac($tok, 'session'), time()]
        );
        if ($row) {
            self::$csrf = $row['_csrf'];
            unset($row['_csrf']);
            self::$user = Users::decorate($row);
        }
        return self::$user;
    }

    public static function require(): array
    {
        $u = self::user();
        if (!$u) {
            if (U::wantsJson()) U::json(['error' => 'auth'], 401);
            U::redirect('/connexion?r=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
        return $u;
    }

    public static function csrf(): string
    {
        self::user();
        return self::$csrf ?? '';
    }

    /** Vérifie l'origine (toutes requêtes POST) et le jeton CSRF (si connecté). */
    public static function checkPost(bool $needCsrf = true): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            exit;
        }
        $host = parse_url(cfg('base_url'), PHP_URL_HOST);
        $origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
        if ($origin !== '' && $origin !== 'null' && parse_url($origin, PHP_URL_HOST) !== $host) {
            http_response_code(403);
            exit('Origine refusée');
        }
        if ($needCsrf) {
            $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
            if (self::csrf() === '' || !hash_equals(self::csrf(), (string)$t)) {
                if (U::wantsJson()) U::json(['error' => 'csrf'], 403);
                View::message('Session expirée', 'Rechargez la page et réessayez.', 403);
            }
        }
    }

    public static function login(int $userId): void
    {
        $tok = U::token();
        $exp = time() + 86400 * (int)cfg('session_days', 90);
        Db::q('DELETE FROM sessions WHERE expires_at < ?', [time()]);
        Db::q('INSERT INTO sessions(token_hash, user_id, csrf, expires_at) VALUES (?,?,?,?)',
            [U::hmac($tok, 'session'), $userId, U::token(), $exp]);
        self::setCookie($tok, $exp);
        self::$user = false;
        $_COOKIE[self::COOKIE] = $tok;
    }

    public static function logout(): void
    {
        $tok = $_COOKIE[self::COOKIE] ?? '';
        if ($tok !== '') Db::q('DELETE FROM sessions WHERE token_hash = ?', [U::hmac($tok, 'session')]);
        self::setCookie('', time() - 3600);
        self::$user = null;
    }

    private static function setCookie(string $v, int $exp): void
    {
        setcookie(self::COOKIE, $v, [
            'expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => str_starts_with(cfg('base_url'), 'https://'),
        ]);
    }

    // --- Code de connexion par email (10 min, 3 essais) ---

    public static function sendCode(string $email): bool
    {
        $email = trim($email);
        if (!U::validEmail($email)) return false;
        $hash = U::emailHash($email);
        if (Users::isBanned($hash)) return true; // pas d'information sur le bannissement
        if (!U::rate('code|' . $hash, 5, 3600) || !U::rate('codeip|' . U::ip(), 20, 3600)) return true;

        $user = Users::findOrCreate($email);
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Db::q('UPDATE users SET code_hash = ?, code_exp = ?, code_essais = 0 WHERE id = ?',
            [U::hmac($user['id'] . '|' . $code, 'code'), time() + 600, $user['id']]);

        $txt = "Votre code de connexion à " . cfg('site_name') . " : $code\n\n"
            . "Il expire dans 10 minutes (3 essais maximum).\n";
        if (!$user['charte_validee']) {
            $txt .= "\nAvant de publier, vous devrez valider la charte :\n" . Users::charteLink((int)$user['id']) . "\n";
        }
        $txt .= "\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n";
        Mailer::send($email, cfg('site_name') . ' — code : ' . $code, $txt);
        return true;
    }

    /** @return int|string user id, ou message d'erreur */
    public static function verifyCode(string $email, string $code)
    {
        $user = Db::one('SELECT * FROM users WHERE email_hash = ? AND banni = 0', [U::emailHash($email)]);
        if (!$user || !$user['code_hash']) return 'Aucun code en cours. Demandez-en un nouveau.';
        if ((int)$user['code_exp'] < time()) return 'Code expiré. Demandez-en un nouveau.';
        if ((int)$user['code_essais'] >= 3) return 'Trop d\'essais. Demandez un nouveau code.';
        $ok = hash_equals($user['code_hash'], U::hmac($user['id'] . '|' . preg_replace('/\D/', '', $code), 'code'));
        if (!$ok) {
            Db::q('UPDATE users SET code_essais = code_essais + 1 WHERE id = ?', [$user['id']]);
            $left = 2 - (int)$user['code_essais'];
            if ($left <= 0) {
                Db::q('UPDATE users SET code_hash = NULL WHERE id = ?', [$user['id']]);
                return 'Code incorrect. Plus d\'essai possible : demandez un nouveau code.';
            }
            return "Code incorrect. Il reste $left essai" . ($left > 1 ? 's' : '') . '.';
        }
        Db::q('UPDATE users SET code_hash = NULL, code_exp = NULL, code_essais = 0 WHERE id = ?', [$user['id']]);
        return (int)$user['id'];
    }
}
