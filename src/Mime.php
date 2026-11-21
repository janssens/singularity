<?php
declare(strict_types=1);

/**
 * Parseur MIME minimal (sans extension mailparse) : suffisant pour extraire
 * l'expéditeur, le sujet et les images JPEG (pièce jointe ou inline / data URI).
 */
final class Mime
{
    public static function parse(string $raw): array
    {
        [$headers, $body] = self::split($raw);
        $from = self::header($headers, 'from') ?? '';
        $email = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : trim($from);
        $images = [];
        $html = '';
        self::walk($headers, $body, $images, $html, 0);

        // Images incluses en data URI dans le corps HTML
        if ($html && preg_match_all('#data:image/jpe?g;base64,([A-Za-z0-9+/=\s]+)#i', $html, $mm)) {
            foreach ($mm[1] as $b64) {
                $d = base64_decode(preg_replace('/\s+/', '', $b64), true);
                if ($d !== false) $images[] = $d;
            }
        }
        return [
            'from'    => trim($email),
            'subject' => self::decodeHeader(self::header($headers, 'subject') ?? ''),
            'auth'    => implode(' ', array_merge($headers['authentication-results'] ?? [], $headers['received-spf'] ?? [])),
            'auto'    => self::header($headers, 'auto-submitted') ?? '',
            'images'  => $images,
        ];
    }

    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        if ($pos === false) return [self::headers($raw), ''];
        return [self::headers(substr($raw, 0, $pos)), substr($raw, $pos + 2)];
    }

    private static function headers(string $block): array
    {
        $block = preg_replace("/\n[ \t]+/", ' ', $block); // dépliage
        $out = [];
        foreach (explode("\n", $block) as $line) {
            if (!str_contains($line, ':')) continue;
            [$k, $v] = explode(':', $line, 2);
            $k = strtolower(trim($k));
            $out[$k][] = trim($v);
        }
        return $out;
    }

    private static function header(array $h, string $k): ?string
    {
        return $h[$k][0] ?? null;
    }

    private static function param(string $value, string $name): ?string
    {
        if (preg_match('/' . preg_quote($name, '/') . '\*?=(?:"([^"]*)"|([^;\s]+))/i', $value, $m)) {
            return $m[1] !== '' ? $m[1] : ($m[2] ?? null);
        }
        return null;
    }

    private static function walk(array $headers, string $body, array &$images, string &$html, int $depth): void
    {
        if ($depth > 10) return;
        $ct = self::header($headers, 'content-type') ?? 'text/plain';
        $type = strtolower(trim(strtok($ct, ';')));
        $enc = strtolower(self::header($headers, 'content-transfer-encoding') ?? '');

        if (str_starts_with($type, 'multipart/')) {
            $b = self::param($ct, 'boundary');
            if (!$b) return;
            $parts = explode('--' . $b, $body);
            array_shift($parts); // préambule
            foreach ($parts as $p) {
                if (str_starts_with($p, '--')) break; // fin
                [$ph, $pb] = self::split(ltrim($p, "\n"));
                self::walk($ph, $pb, $images, $html, $depth + 1);
            }
            return;
        }

        $data = match ($enc) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body)) ?: '',
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };

        $name = self::param(self::header($headers, 'content-disposition') ?? '', 'filename')
            ?? self::param($ct, 'name') ?? '';
        $isJpeg = in_array($type, ['image/jpeg', 'image/jpg', 'image/pjpeg'], true)
            || ($type === 'application/octet-stream' && preg_match('/\.jpe?g$/i', $name));
        if ($isJpeg) {
            $images[] = $data;
        } elseif ($type === 'text/html') {
            $html .= $data;
        }
    }

    public static function decodeHeader(string $s): string
    {
        if (function_exists('iconv_mime_decode')) {
            $r = @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($r !== false) return trim($r);
        }
        return trim(mb_decode_mimeheader($s));
    }
}
