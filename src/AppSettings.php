<?php

namespace Klxm\Routes;

use Klxm\Routes\Form\Color;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\MediaPicker;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Form\Fieldset;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Translation\Translatable;

use function explode;
use function filemtime;
use function json_encode;
use function md5;
use function preg_split;
use function str_contains;
use function substr;
use function trim;

/**
 * Favicon, app icon and web app of a domain ({@see AppIcons}, {@see WebApp}). Names per language in {@see AppLanguage}.
 */
final class AppSettings
{
    #[Fieldset(new Translatable('routes_app_icon'))]
    #[Checkbox(new Translatable('routes_app_active'), note: new Translatable('routes_app_active_note'))]
    public bool $active = false;

    #[Choice(new Translatable('routes_app_mode'), choices: [
        'letters' => new Translatable('routes_app_mode_letters'),
        'image' => new Translatable('routes_app_mode_image'),
    ])]
    public string $mode = 'letters';

    #[Text(new Translatable('routes_app_text'), note: new Translatable('routes_app_text_note'), maxLength: 2)]
    public string $text = '';

    #[MediaPicker(new Translatable('routes_app_image'), note: new Translatable('routes_app_image_note'), types: ['svg', 'png', 'jpg', 'jpeg', 'webp'], preview: true)]
    public ?Media $image = null;

    #[MediaPicker(new Translatable('routes_app_svg'), note: new Translatable('routes_app_svg_note'), types: ['svg'], preview: true)]
    public ?Media $svg = null;

    #[Choice(new Translatable('routes_app_shape'), choices: [
        'rounded' => new Translatable('routes_app_shape_rounded'),
        'circle' => new Translatable('routes_app_shape_circle'),
        'square' => new Translatable('routes_app_shape_square'),
    ])]
    public string $shape = 'rounded';

    #[Color(new Translatable('routes_app_bg'))]
    public string $bg = '#1f2937';

    #[Color(new Translatable('routes_app_fg'))]
    public string $fg = '#ffffff';

    #[Checkbox(new Translatable('routes_app_dot'))]
    public bool $dot = false;

    #[Color(new Translatable('routes_app_dot_color'))]
    public string $dotColor = '#f59e0b';

    #[Checkbox(new Translatable('routes_app_dark'), note: new Translatable('routes_app_dark_note'))]
    public bool $dark = false;

    #[Color(new Translatable('routes_app_dark_bg'))]
    public string $darkBg = '#f9fafb';

    #[Color(new Translatable('routes_app_dark_fg'))]
    public string $darkFg = '#111827';

    #[Fieldset(new Translatable('routes_app_colors'))]
    #[Color(new Translatable('routes_app_theme'), note: new Translatable('routes_app_theme_note'))]
    public string $theme = '#1f2937';

    #[Color(new Translatable('routes_app_theme_dark'))]
    public string $themeDark = '#111827';

    #[Color(new Translatable('routes_app_background'), note: new Translatable('routes_app_background_note'))]
    public string $background = '#ffffff';

    #[Fieldset(new Translatable('routes_app_pwa'))]
    #[Checkbox(new Translatable('routes_app_manifest'), note: new Translatable('routes_app_manifest_note'))]
    public bool $manifest = true;

    #[Choice(new Translatable('routes_app_display'), choices: [
        'browser' => new Translatable('routes_app_display_browser'),
        'minimal-ui' => new Translatable('routes_app_display_minimal'),
        'standalone' => new Translatable('routes_app_display_standalone'),
    ])]
    public string $display = 'standalone';

    #[Checkbox(new Translatable('routes_app_offline'), note: new Translatable('routes_app_offline_note'))]
    public bool $offline = false;

    #[Textarea(new Translatable('routes_app_shortcuts'), note: new Translatable('routes_app_shortcuts_note'), rows: 3)]
    public string $shortcuts = '';

    /** Font file for letters (only from code, {@see DomainDefinition::app()}); empty: a bold font of the system */
    public string $font = '';

    /** Changes with every setting that changes the pictures: part of their addresses and file names */
    public function version(): string
    {
        return substr(md5((string) json_encode([$this->mode, $this->text, self::stamp($this->image), self::stamp($this->svg), $this->shape, $this->bg, $this->fg,
            $this->dot, $this->dotColor, $this->dark, $this->darkBg, $this->darkFg, $this->font, AppIcons::VERSION])), 0, 10);
    }

    /** File name and time of a picture: a replaced file gives new icons */
    private static function stamp(?Media $media): ?string
    {
        return null === $media ? null : $media->fileName . '@' . $media->updateDate . '@' . (int) @filemtime(Path::media($media->fileName));
    }

    /** @return list<array{name: string, url: string}> */
    public function shortcutList(): array
    {
        $out = [];
        foreach ((array) preg_split('~\R~', $this->shortcuts) as $line) {
            $line = (string) $line;
            if (str_contains($line, '|')) {
                [$name, $url] = explode('|', $line, 2);
                if ('' !== trim($name) && '' !== trim($url)) {
                    $out[] = ['name' => trim($name), 'url' => trim($url)];
                }
            }
        }

        return $out;
    }
}
