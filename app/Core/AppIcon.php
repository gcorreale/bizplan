<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Icone PWA e apple-touch derivate dall'icona di Admin → Aspetto.
 * Se manca, usa il marchio BizPlan (casa verde), non i PNG di FamilyPlan.
 */
final class AppIcon
{
    /** @var array<string, array{size:int, maskable:bool}> */
    public const VARIANTS = [
        '180' => ['size' => 180, 'maskable' => false],
        '192' => ['size' => 192, 'maskable' => false],
        '512' => ['size' => 512, 'maskable' => false],
        'maskable' => ['size' => 512, 'maskable' => true],
    ];

    public static function url(string $variant): string
    {
        if (!isset(self::VARIANTS[$variant])) {
            $variant = '192';
        }

        return '/icon/' . $variant . '.png?v=' . self::version();
    }

    public static function version(): string
    {
        $paths = [self::sourcePath()];
        $primary = Settings::get('color_primary', '#1F5C45');
        $accent = Settings::get('color_accent', '#D4784A');
        $stamp = $primary . '|' . $accent;
        foreach ($paths as $path) {
            if ($path !== null && is_file($path)) {
                $mtime = filemtime($path);
                if ($mtime !== false) {
                    $stamp .= '|' . $mtime;
                }
            }
        }

        return substr(hash('sha256', $stamp), 0, 12);
    }

    public static function clearCache(): void
    {
        $dir = App::path('storage/cache/icons');
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*.png') ?: [] as $file) {
            @unlink($file);
        }
    }

    public static function png(string $variant): string
    {
        if (!isset(self::VARIANTS[$variant])) {
            $variant = '192';
        }
        $meta = self::VARIANTS[$variant];
        $size = $meta['size'];
        $maskable = $meta['maskable'];
        $cache = self::cachePath($variant);
        if (is_file($cache) && is_readable($cache)) {
            $cached = file_get_contents($cache);
            if (is_string($cached) && str_starts_with($cached, "\x89PNG")) {
                return $cached;
            }
        }
        $body = '';
        if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
            try {
                $image = self::render($size, $maskable);
                ob_start();
                $ok = imagepng($image, null, 6);
                $raw = (string) ob_get_clean();
                imagedestroy($image);
                if ($ok && $raw !== '') {
                    $body = $raw;
                }
            } catch (\Throwable) {
                $body = '';
            }
        }
        if ($body === '' || !str_starts_with($body, "\x89PNG")) {
            $fallback = self::staticFallback($variant);
            if ($fallback !== null) {
                return $fallback;
            }
            throw new \RuntimeException('Impossibile generare l’icona.');
        }
        $dir = dirname($cache);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($cache, $body);
        }

        return $body;
    }

    private static function staticFallback(string $variant): ?string
    {
        $map = [
            '180' => 'apple-touch-icon.png',
            '192' => 'icon-192.png',
            '512' => 'icon-512.png',
            'maskable' => 'icon-maskable-512.png',
        ];
        $name = $map[$variant] ?? null;
        if ($name === null) {
            return null;
        }
        $path = App::path('public/assets/img/' . $name);
        if (!is_file($path)) {
            return null;
        }
        $body = file_get_contents($path);

        return is_string($body) && str_starts_with($body, "\x89PNG") ? $body : null;
    }

    /** Scrive i PNG statici di default usati come fallback legacy. */
    public static function writeStaticDefaults(): void
    {
        $map = [
            'apple-touch-icon.png' => ['size' => 180, 'maskable' => false],
            'icon-192.png' => ['size' => 192, 'maskable' => false],
            'icon-512.png' => ['size' => 512, 'maskable' => false],
            'icon-maskable-512.png' => ['size' => 512, 'maskable' => true],
        ];
        $dir = App::path('public/assets/img');
        foreach ($map as $name => $meta) {
            $image = self::drawBrandMark($meta['size'], $meta['maskable'], '#1F5C45', '#D4784A');
            imagepng($image, $dir . '/' . $name, 6);
            imagedestroy($image);
        }
    }

    private static function render(int $size, bool $maskable): \GdImage
    {
        $primary = self::hex(Settings::get('color_primary', '#1F5C45'), '#1F5C45');
        $accent = self::hex(Settings::get('color_accent', '#D4784A'), '#D4784A');
        $source = self::sourcePath();
        if ($source === null) {
            return self::drawBrandMark($size, $maskable, $primary, $accent);
        }
        $loaded = self::loadRaster($source);
        if ($loaded === null) {
            return self::drawBrandMark($size, $maskable, $primary, $accent);
        }

        return self::fitOntoCanvas($loaded, $size, $maskable, $primary);
    }

    private static function sourcePath(): ?string
    {
        $favicon = Settings::get('favicon_path', '');
        if ($favicon !== '' && str_starts_with($favicon, '/uploads/')) {
            $path = App::path('public' . $favicon);
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private static function cachePath(string $variant): string
    {
        return App::path('storage/cache/icons/' . self::version() . '-' . $variant . '.png');
    }

    private static function loadRaster(string $path): ?\GdImage
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path) ?: '';
        $image = match ($mime) {
            'image/png' => @imagecreatefrompng($path),
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if ($image instanceof \GdImage) {
            return $image;
        }
        // SVG / ICO e altri formati: prova a leggere come PNG se il contenuto lo permette.
        if (str_ends_with(strtolower($path), '.svg')) {
            return null;
        }

        return null;
    }

    private static function fitOntoCanvas(\GdImage $source, int $size, bool $maskable, string $primary): \GdImage
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

        [$pr, $pg, $pb] = self::rgb($primary);
        if ($maskable) {
            $fill = imagecolorallocate($canvas, $pr, $pg, $pb);
            imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $fill);
        } else {
            $radius = (int) round($size * 0.22);
            $fill = imagecolorallocate($canvas, $pr, $pg, $pb);
            self::filledRoundRect($canvas, 0, 0, $size - 1, $size - 1, $radius, $fill);
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $safe = $maskable ? 0.80 : 0.72;
        $box = (int) floor($size * $safe);
        $scale = min($box / max(1, $srcW), $box / max(1, $srcH));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));
        $dstX = (int) floor(($size - $dstW) / 2);
        $dstY = (int) floor(($size - $dstH) / 2);
        imagecopyresampled($canvas, $source, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
        imagedestroy($source);

        return $canvas;
    }

    private static function drawBrandMark(int $size, bool $maskable, string $primary, string $accent): \GdImage
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);
        if (function_exists('imageantialias')) {
            @imageantialias($canvas, true);
        }
        [$pr, $pg, $pb] = self::rgb($primary);
        [$ar, $ag, $ab] = self::rgb($accent);
        $bg = imagecolorallocate($canvas, $pr, $pg, $pb);
        $paper = imagecolorallocate($canvas, 251, 248, 243);
        $door = imagecolorallocate($canvas, $ar, $ag, $ab);
        if ($maskable) {
            imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $bg);
        } else {
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefill($canvas, 0, 0, $transparent);
            $radius = (int) round($size * 0.22);
            self::filledRoundRect($canvas, 0, 0, $size - 1, $size - 1, $radius, $bg);
        }

        $pad = $maskable ? 0.18 : 0.16;
        $left = (int) round($size * $pad);
        $right = $size - $left;
        $top = (int) round($size * 0.28);
        $bottom = (int) round($size * 0.78);
        $midX = (int) round($size / 2);
        $roofY = (int) round($size * 0.22);
        $stroke = max(2, (int) round($size * 0.045));

        // Tetto e corpo casa
        self::thickLine($canvas, $left, $top, $midX, $roofY, $paper, $stroke);
        self::thickLine($canvas, $midX, $roofY, $right, $top, $paper, $stroke);
        self::thickLine($canvas, $left, $top, $left, $bottom, $paper, $stroke);
        self::thickLine($canvas, $right, $top, $right, $bottom, $paper, $stroke);
        self::thickLine($canvas, $left, $bottom, $right, $bottom, $paper, $stroke);

        // Porta
        $doorW = (int) round($size * 0.18);
        $doorH = (int) round($size * 0.28);
        $doorX = $midX - (int) floor($doorW / 2);
        $doorY = $bottom - $doorH;
        imagefilledrectangle($canvas, $doorX, $doorY, $doorX + $doorW, $bottom, $door);

        return $canvas;
    }

    private static function thickLine(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $color, int $thickness): void
    {
        if ($thickness <= 1) {
            imageline($img, $x1, $y1, $x2, $y2, $color);
            return;
        }
        imagesetthickness($img, $thickness);
        imageline($img, $x1, $y1, $x2, $y2, $color);
        imagesetthickness($img, 1);
    }

    private static function filledRoundRect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $radius = max(0, min($radius, (int) floor(min($x2 - $x1, $y2 - $y1) / 2)));
        imagefilledrectangle($img, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
        imagefilledellipse($img, $x1 + $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x2 - $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x1 + $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x2 - $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
    }

    private static function hex(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1) {
            return strtoupper($value);
        }

        return $fallback;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim(self::hex($hex, '#1F5C45'), '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
