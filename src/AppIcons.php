<?php

namespace Klxm\Routes;

use GdImage;
use Imagick;
use ImagickPixel;
use Redaxo\Core\Filesystem\Dir;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\MediaPool\Media;
use Throwable;

use function base64_encode;
use function class_exists;
use function count;
use function function_exists;
use function hexdec;
use function imagealphablending;
use function imagecolorallocate;
use function imagecolorallocatealpha;
use function imagecolorat;
use function imagecopyresampled;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagefill;
use function imagefilledellipse;
use function imagefilledrectangle;
use function imagepng;
use function imagesavealpha;
use function imagesetpixel;
use function imagesx;
use function imagesy;
use function imagettfbbox;
use function imagettftext;
use function in_array;
use function intdiv;
use function is_file;
use function ltrim;
use function max;
use function mb_strlen;
use function mb_strtoupper;
use function mb_substr;
use function min;
use function ob_get_clean;
use function ob_start;
use function pack;
use function preg_match;
use function preg_replace;
use function round;
use function sqrt;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Favicon and app icons of a domain from letters or a picture of the media pool – after the AppIcons of KLXM Studio.
 *
 * Files (in the data folder of routes, one folder per domain and version): favicon.ico (16/32/48), favicon.svg (letters
 * or an SVG picture, with dark mode), icon-32.png, apple-touch-icon.png (180, full area), icon-192.png, icon-512.png,
 * icon-maskable-512.png (content in the safe zone of 80 %). GD with FreeType draws, four to eight times larger for smooth
 * edges; SVG pictures need Imagick.
 */
final class AppIcons
{
    /** Raise when the drawing changes: all icons are drawn again */
    public const string VERSION = '1';

    /** file => [size, purpose] */
    public const array PNG = [
        'icon-32.png' => [32, 'any'],
        'icon-192.png' => [192, 'any'],
        'icon-512.png' => [512, 'any'],
        'apple-touch-icon.png' => [180, 'apple'],
        'icon-maskable-512.png' => [512, 'maskable'],
    ];

    public const array FILES = ['favicon.ico', 'favicon.svg', ...['icon-32.png', 'icon-192.png', 'icon-512.png', 'apple-touch-icon.png', 'icon-maskable-512.png']];

    /** Why no icons can be drawn on this server (null: they can) */
    public static function problem(AppSettings $s): ?string
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
            return 'routes_app_no_gd';
        }
        if ('image' === $s->mode) {
            if (null === $s->image || !is_file(Path::media($s->image->fileName))) {
                return 'routes_app_no_image';
            }
            if (self::isSvg($s->image) && !self::canRasterize()) {
                return 'routes_app_no_imagick';
            }
        } elseif (null === self::font($s)) {
            return 'routes_app_no_font';
        }

        return null;
    }

    /** Path of a file, drawn on first use; null if it cannot be drawn or does not exist for these settings */
    public static function file(string $domain, AppSettings $s, string $file, string $title = ''): ?string
    {
        if (!in_array($file, self::FILES, true)) {
            return null;
        }
        $dir = RoutesAddon::instance()->getDataPath('icons/' . self::folder($domain) . '/' . $s->version() . '/');
        $path = $dir . $file;
        if (is_file($path)) {
            return $path;
        }
        if ('favicon.svg' === $file) {
            $svg = self::svg($s, $title);
            if (null === $svg) {
                return null;
            }
            File::put($path, $svg);

            return $path;
        }
        if (null !== self::problem($s)) {
            return null;
        }
        // another version of the domain is outdated
        Dir::delete(RoutesAddon::instance()->getDataPath('icons/' . self::folder($domain) . '/'));
        $png = [];
        foreach ([16, 32, 48] as $px) {
            $png[$px] = self::png(self::render($s, $px, 'any', $title));
        }
        File::put($dir . 'favicon.ico', self::ico($png));
        foreach (self::PNG as $name => [$size, $purpose]) {
            File::put($dir . $name, 32 === $size ? $png[32] : self::png(self::render($s, $size, $purpose, $title)));
        }

        return is_file($path) ? $path : null;
    }

    /** Has the domain an SVG favicon? */
    public static function hasSvg(AppSettings $s): bool
    {
        return 'letters' === $s->mode || null !== $s->svg || null !== $s->image && self::isSvg($s->image);
    }

    /**
     * Pictures for the preview in the backend, without saving.
     *
     * @return array<string, string> purpose => data URI
     */
    public static function preview(AppSettings $s, string $title = ''): array
    {
        if (null !== self::problem($s)) {
            return [];
        }
        $uri = static fn (GdImage $img): string => 'data:image/png;base64,' . base64_encode(self::png($img));
        $out = [
            'favicon' => $uri(self::render($s, 32, 'any', $title)),
            'any' => $uri(self::render($s, 192, 'any', $title)),
            'apple' => $uri(self::render($s, 180, 'apple', $title)),
            'maskable' => $uri(self::render($s, 192, 'maskable', $title)),
        ];
        if (null !== ($svg = self::svg($s, $title))) {
            $out['svg'] = 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        return $out;
    }

    /** Letters of the icon: the setting, else the first letter of the title */
    public static function letters(AppSettings $s, string $title): string
    {
        $text = trim($s->text);
        if ('' === $text) {
            $text = mb_strtoupper(mb_substr(trim((string) preg_replace('~^(https?://)?(www\.)?~i', '', $title)), 0, 1));
        }

        return '' !== $text ? mb_substr($text, 0, 2) : '•';
    }

    /**
     * Draws one icon. any: shape from the settings, transparent outside · apple: full area (iOS rounds itself) ·
     * maskable: full area, content within 80 %.
     */
    public static function render(AppSettings $s, int $size, string $purpose = 'any', string $title = ''): GdImage
    {
        $ss = $size <= 64 ? 8 : 4;
        $big = min(2048, $size * $ss);
        $img = self::canvas($big);
        $bg = self::color($img, $s->bg);
        $content = match ($purpose) {
            'maskable' => 0.8,
            'apple' => 0.9,
            default => 1.0,
        };
        $source = 'image' === $s->mode && null !== $s->image ? self::load($s->image) : null;

        if (null !== $source) {
            if ('any' !== $purpose) {
                imagefilledrectangle($img, 0, 0, $big, $big, $bg);
            }
            [$sx, $sy, $side] = self::square($source, $s->image);
            $d = (int) round($big * $content);
            $o = (int) round(($big - $d) / 2);
            imagecopyresampled($img, $source, $o, $o, $sx, $sy, $d, $d, $side, $side);
        } else {
            if ('any' === $purpose) {
                self::shape($img, $big, $s->shape, $bg);
            } else {
                imagefilledrectangle($img, 0, 0, $big, $big, $bg);
            }
            self::drawLetters($img, $big, $s, self::letters($s, $title), $content * ('any' === $purpose && 'circle' === $s->shape ? 0.92 : 1));
        }

        $out = self::canvas($size);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $size, $size, $big, $big);
        if (null !== $source && 'any' === $purpose && 'square' !== $s->shape) {
            self::mask($out, $size, $s->shape);
        }

        return $out;
    }

    /** SVG favicon: letters (with dark mode) or the SVG picture itself */
    public static function svg(AppSettings $s, string $title = ''): ?string
    {
        if ('image' === $s->mode) {
            // own SVG (e.g. with gradients, which Imagick draws wrong), else the picture if it is an SVG
            $file = $s->svg ?? (null !== $s->image && self::isSvg($s->image) ? $s->image : null);

            return null !== $file && is_file(Path::media($file->fileName)) ? File::get(Path::media($file->fileName)) : null;
        }
        $text = self::letters($s, $title);
        $long = mb_strlen($text) > 1;
        $shape = match ($s->shape) {
            'circle' => '<circle class="b" cx="50" cy="50" r="50"/>',
            'square' => '<rect class="b" width="100" height="100"/>',
            default => '<rect class="b" width="100" height="100" rx="22"/>',
        };
        $size = $long ? 46 : 64;
        $dot = $s->dot ? '<circle class="d" cx="' . ($long ? 88 : 80) . '" cy="66" r="' . ($long ? 6 : 8) . '"/>' : '';
        $x = $s->dot ? 44 : 50;
        $css = '.b{fill:' . $s->bg . '}.t{fill:' . $s->fg . '}.d{fill:' . $s->dotColor . '}';
        if ($s->dark) {
            $css .= '@media (prefers-color-scheme:dark){.b{fill:' . $s->darkBg . '}.t{fill:' . $s->darkFg . '}}';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><style>' . $css . '</style>' . $shape
            . '<text class="t" x="' . $x . '" y="50" dy=".35em" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif" font-weight="700" font-size="' . $size . '">'
            . \Redaxo\Core\View\escape($text) . '</text>' . $dot . '</svg>';
    }

    public static function ico(array $pngs): string
    {
        $head = pack('vvv', 0, 1, count($pngs));
        $dir = '';
        $body = '';
        $offset = 6 + 16 * count($pngs);
        foreach ($pngs as $size => $data) {
            $dir .= pack('CCCCvvVV', $size >= 256 ? 0 : $size, $size >= 256 ? 0 : $size, 0, 0, 1, 32, strlen($data), $offset);
            $body .= $data;
            $offset += strlen($data);
        }

        return $head . $dir . $body;
    }

    private static function folder(string $domain): string
    {
        return trim((string) preg_replace('~[^a-z0-9.-]+~', '-', strtolower($domain)), '-') ?: 'default';
    }

    private static function canvas(int $size): GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagealphablending($img, false);
        imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        imagesavealpha($img, true);

        return $img;
    }

    private static function font(AppSettings $s): ?string
    {
        foreach (['' !== $s->font ? $s->font : null, '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf', '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf', '/System/Library/Fonts/Supplemental/Arial Bold.ttf', 'C:/Windows/Fonts/arialbd.ttf'] as $f) {
            if (null !== $f && is_file($f)) {
                return $f;
            }
        }

        return null;
    }

    /** Letters in the middle (cap height), optionally with an accent dot */
    private static function drawLetters(GdImage $img, int $size, AppSettings $s, string $text, float $scale): void
    {
        $font = self::font($s);
        if (null === $font) {
            return;
        }
        $pt = $size * (mb_strlen($text) > 1 ? 0.36 : 0.56) * $scale;
        $box = (array) imagettfbbox($pt, 0, $font, $text);
        $tw = $box[2] - $box[0];
        $capTop = -$box[5];
        $dotR = $s->dot ? $pt * 0.13 : 0;
        $gap = $s->dot ? $pt * 0.05 : 0;
        $total = $tw + ($s->dot ? $gap + 2 * $dotR : 0);
        $x = ($size - $total) / 2 - $box[0];
        $baseline = $size / 2 + $capTop / 2;
        imagettftext($img, $pt, 0, (int) round($x), (int) round($baseline), self::color($img, $s->fg), $font, $text);
        if ($s->dot) {
            $cx = $x + $box[0] + $tw + $gap + $dotR;
            imagefilledellipse($img, (int) round($cx), (int) round($baseline - $dotR), (int) round($dotR * 2), (int) round($dotR * 2), self::color($img, $s->dotColor));
        }
    }

    private static function shape(GdImage $img, int $size, string $shape, int $color): void
    {
        if ('circle' === $shape) {
            imagefilledellipse($img, intdiv($size, 2), intdiv($size, 2), $size, $size, $color);

            return;
        }
        if ('square' === $shape) {
            imagefilledrectangle($img, 0, 0, $size, $size, $color);

            return;
        }
        $r = (int) round($size * 0.22);
        imagefilledrectangle($img, $r, 0, $size - $r - 1, $size - 1, $color);
        imagefilledrectangle($img, 0, $r, $size - 1, $size - $r - 1, $color);
        foreach ([[$r, $r], [$size - $r - 1, $r], [$r, $size - $r - 1], [$size - $r - 1, $size - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }

    /** Round corners or circle for pictures, smoothed by coverage */
    private static function mask(GdImage $img, int $size, string $shape): void
    {
        imagealphablending($img, false);
        $r = 'circle' === $shape ? $size / 2 : $size * 0.22;
        for ($y = 0; $y < $size; ++$y) {
            for ($x = 0; $x < $size; ++$x) {
                $px = $x + 0.5;
                $py = $y + 0.5;
                $cx = min(max($px, $r), $size - $r);
                $cy = min(max($py, $r), $size - $r);
                $cover = max(0.0, min(1.0, $r - sqrt(($px - $cx) ** 2 + ($py - $cy) ** 2) + 0.5));
                if ($cover >= 1.0) {
                    continue;
                }
                $c = imagecolorat($img, $x, $y);
                $a = ($c >> 24) & 0x7F;
                imagesetpixel($img, $x, $y, ((int) round(127 - (127 - $a) * $cover) << 24) | ($c & 0xFFFFFF));
            }
        }
    }

    /** @return array{int, int, int} square section around the focus point: x, y, side */
    private static function square(GdImage $src, ?Media $media): array
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $fx = $media?->focusPoint?->x ?? 50.0;
        $fy = $media?->focusPoint?->y ?? 50.0;

        return [
            (int) max(0, min($w - $side, round($fx / 100 * $w - $side / 2))),
            (int) max(0, min($h - $side, round($fy / 100 * $h - $side / 2))),
            $side,
        ];
    }

    private static function load(Media $media): ?GdImage
    {
        $file = Path::media($media->fileName);
        if (!is_file($file)) {
            return null;
        }
        if (self::isSvg($media)) {
            return self::rasterize($file, 1024);
        }
        $img = @imagecreatefromstring((string) File::get($file));

        return $img instanceof GdImage ? $img : null;
    }

    private static function isSvg(Media $media): bool
    {
        return str_ends_with(strtolower($media->fileName), '.svg');
    }

    private static function canRasterize(): bool
    {
        return class_exists(Imagick::class) && [] !== Imagick::queryFormats('SVG');
    }

    private static function rasterize(string $file, int $size): ?GdImage
    {
        if (!self::canRasterize()) {
            return null;
        }
        try {
            $im = new Imagick();
            $im->setBackgroundColor(new ImagickPixel('transparent'));
            $im->setResolution(384, 384);
            $im->readImage($file);
            $im->setImageFormat('png32');
            $im->thumbnailImage($size, $size, true);
            $img = imagecreatefromstring($im->getImageBlob());

            return $img instanceof GdImage ? $img : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function color(GdImage $img, string $hex): int
    {
        $hex = ltrim($hex, '#');
        if (1 !== preg_match('~^[0-9a-f]{6}$~i', $hex)) {
            $hex = '000000';
        }

        return (int) imagecolorallocate($img, (int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2)));
    }

    private static function png(GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }
}
