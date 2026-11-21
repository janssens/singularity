<?php
declare(strict_types=1);

/**
 * Fichiers images.
 *  - original JPEG : storage/originals/{id}.jpg (jamais exposé)
 *  - WebP publics  : public/media/{id}_{hd|th}.webp (servis directement par Apache)
 *  - WebP privés   : storage/private/{id}_{hd|th}.webp (en attente / restreint / privé, servis via PHP après contrôle)
 */
final class Images
{
    public const KINDS = ['hd', 'th'];

    public static function original(string $id): string { return STORAGE . "/originals/$id.jpg"; }
    public static function privatePath(string $id, string $k): string { return STORAGE . "/private/{$id}_$k.webp"; }
    public static function publicPath(string $id, string $k): string { return PUB . "/media/{$id}_$k.webp"; }
    public static function url(string $id, string $k): string { return "/media/{$id}_$k.webp"; }

    /** @return string|null message d'erreur si le fichier est refusé */
    public static function check(string $data): ?string
    {
        if ($data === '') return 'Fichier vide.';
        if (strlen($data) > (int)cfg('max_upload_bytes')) return 'Image trop lourde (5 Mo maximum).';
        $info = @getimagesizefromstring($data);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return 'Seul le format JPEG est accepté.';
        if ($info[0] * $info[1] > 60_000_000) return 'Image trop grande (60 mégapixels maximum).';
        return null;
    }

    /** Convertit le JPEG en WebP HD + miniature (stockés en privé). Retourne les dimensions. */
    public static function process(string $id, string $data): array
    {
        if (!function_exists('imagewebp')) throw new RuntimeException('GD sans support WebP');
        file_put_contents(self::original($id), $data);
        $src = @imagecreatefromstring($data);
        if (!$src) throw new RuntimeException('JPEG illisible');
        $src = self::orient($src, $data);

        $w = imagesx($src);
        $h = imagesy($src);
        $max = (int)cfg('hd_max_side');
        $scale = min(1, $max / max($w, $h));
        [$hw, $hh] = [max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale))];
        $hd = self::resize($src, $hw, $hh);
        imagewebp($hd, self::privatePath($id, 'hd'), (int)cfg('webp_quality'));

        // Miniature : hauteur fixe (les lignes de la home ont une hauteur constante)
        $tScale = min(1, (int)cfg('thumb_height') / $h);
        $thumb = self::resize($src, max(1, (int)round($w * $tScale)), max(1, (int)round($h * $tScale)));
        imagewebp($thumb, self::privatePath($id, 'th'), (int)cfg('webp_quality') - 5);
        $realTw = imagesx($thumb);
        $realTh = imagesy($thumb);

        imagedestroy($src);
        imagedestroy($hd);
        imagedestroy($thumb);
        return ['width' => $hw, 'height' => $hh, 'tw' => $realTw, 'th' => $realTh];
    }

    private static function resize($src, int $w, int $h)
    {
        if (imagesx($src) === $w && imagesy($src) === $h) {
            $dst = imagecreatetruecolor($w, $h);
            imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
            return $dst;
        }
        $dst = imagecreatetruecolor($w, $h);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
        return $dst;
    }

    /** Applique l'orientation EXIF (les métadonnées sont ensuite supprimées par le ré-encodage). */
    private static function orient($img, string $data)
    {
        if (!function_exists('exif_read_data')) return $img;
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($data));
        $o = (int)($exif['Orientation'] ?? 1);
        $r = match ($o) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
        if ($o === 2 || $o === 4) imageflip($r, $o === 2 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        if ($r !== $img) imagedestroy($img);
        return $r;
    }

    /** Place les fichiers WebP côté public (Apache) ou privé (PHP). */
    public static function place(string $id, bool $public): void
    {
        foreach (self::KINDS as $k) {
            [$from, $to] = $public
                ? [self::privatePath($id, $k), self::publicPath($id, $k)]
                : [self::publicPath($id, $k), self::privatePath($id, $k)];
            if (is_file($from)) rename($from, $to);
        }
    }

    public static function deleteFiles(string $id): void
    {
        U::unlink(self::original($id));
        foreach (self::KINDS as $k) {
            U::unlink(self::privatePath($id, $k));
            U::unlink(self::publicPath($id, $k));
        }
    }

    /** Sert un fichier privé (après contrôle d'accès fait par l'appelant). */
    public static function serve(string $id, string $k): never
    {
        $f = self::privatePath($id, $k);
        if (!is_file($f)) $f = self::publicPath($id, $k);
        if (!is_file($f)) { http_response_code(404); exit; }
        header('Content-Type: image/webp');
        header('Content-Length: ' . filesize($f));
        header('Cache-Control: private, max-age=86400');
        readfile($f);
        exit;
    }
}
