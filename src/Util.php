<?php
declare(strict_types=1);

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return rtrim(cfg('base_url'), '/') . $path;
}

final class U
{
    public static function hmac(string $data, string $purpose = 'generic'): string
    {
        return hash_hmac('sha256', $purpose . '|' . $data, cfg('secret'));
    }

    public static function normEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function emailHash(string $email): string
    {
        return self::hmac(self::normEmail($email), 'email');
    }

    public static function validEmail(string $email): bool
    {
        $email = trim($email);
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        $domain = substr(strrchr($email, '@'), 1);
        // Vérification du domaine : doit avoir un MX (ou un A, cf. RFC 5321)
        if (cfg('check_mx', true) && function_exists('checkdnsrr')) {
            return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A');
        }
        return true;
    }

    /** Identifiant aléatoire base62 non devinable */
    public static function rid(int $len = 10): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $out = '';
        for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, 61)];
        return $out;
    }

    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function addDays(string $ymd, int $n): string
    {
        return (new DateTimeImmutable($ymd))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
    }

    public static function tomorrowStart(): int
    {
        return (new DateTimeImmutable('tomorrow'))->getTimestamp();
    }

    public static function frDate(string $ymd): string
    {
        static $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        static $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $d = new DateTimeImmutable($ymd);
        return $jours[(int)$d->format('w')] . ' ' . (int)$d->format('j') . ' ' . $mois[(int)$d->format('n')] . ' ' . $d->format('Y');
    }

    public static function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /** true si l'action est autorisée ; enregistre l'occurrence. */
    public static function rate(string $key, int $max, int $windowSec): bool
    {
        $k = self::hmac($key, 'rate');
        $since = time() - $windowSec;
        Db::q('DELETE FROM rate WHERE t < ?', [time() - 86400]);
        $n = (int)Db::val('SELECT COUNT(*) FROM rate WHERE k = ? AND t >= ?', [$k, $since]);
        if ($n >= $max) return false;
        Db::q('INSERT INTO rate(k, t) VALUES (?, ?)', [$k, time()]);
        return true;
    }

    public static function redirect(string $to, int $code = 303): never
    {
        header('Location: ' . $to, true, $code);
        exit;
    }

    public static function json($data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }

    /** Écriture atomique d'un fichier */
    public static function writeFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $tmp = $path . '.tmp' . getmypid();
        file_put_contents($tmp, $content);
        rename($tmp, $path);
    }

    public static function unlink(string $path): void
    {
        if (is_file($path)) @unlink($path);
    }
}
