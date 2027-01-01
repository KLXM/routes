<?php

namespace Klxm\Routes;

use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\Number;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Form\Fieldset;
use Redaxo\Core\Translation\Translatable;

use function explode;
use function preg_split;
use function str_contains;
use function trim;

/**
 * URL scheme of a domain ({@see RoutesScheme}). Empty values keep yrewrite's behaviour, so a domain without settings keeps
 * its addresses.
 */
final class SchemeSettings
{
    #[Fieldset(new Translatable('routes_scheme_addresses'))]
    #[Choice(new Translatable('routes_scheme_suffix'), choices: [
        '' => new Translatable('routes_scheme_inherit'),
        '/' => new Translatable('routes_scheme_suffix_slash'),
        '.html' => new Translatable('routes_scheme_suffix_html'),
        'none' => new Translatable('routes_scheme_suffix_none'),
    ])]
    public string $suffix = '';

    #[Choice(new Translatable('routes_scheme_category_suffix'), choices: [
        '' => new Translatable('routes_scheme_same'),
        '/' => new Translatable('routes_scheme_suffix_slash'),
        '.html' => new Translatable('routes_scheme_suffix_html'),
        'none' => new Translatable('routes_scheme_suffix_none'),
    ])]
    public string $categorySuffix = '';

    #[Choice(new Translatable('routes_scheme_path'), choices: [
        'full' => new Translatable('routes_scheme_path_full'),
        'category' => new Translatable('routes_scheme_path_category'),
        'flat' => new Translatable('routes_scheme_path_flat'),
    ], note: new Translatable('routes_scheme_path_note'))]
    public string $path = 'full';

    #[Textarea(new Translatable('routes_scheme_languages'), note: new Translatable('routes_scheme_languages_note'), rows: 2)]
    public string $languages = '';

    #[Choice(new Translatable('routes_scheme_first'), choices: [
        '' => new Translatable('routes_scheme_first_off'),
        'empty' => new Translatable('routes_scheme_first_empty'),
        'always' => new Translatable('routes_scheme_first_always'),
    ], note: new Translatable('routes_scheme_first_note'))]
    public string $firstArticle = '';

    #[Fieldset(new Translatable('routes_scheme_slugs'))]
    #[Choice(new Translatable('routes_scheme_charset'), choices: [
        '' => new Translatable('routes_scheme_inherit'),
        'ascii' => new Translatable('routes_scheme_charset_ascii'),
        'unicode' => new Translatable('routes_scheme_charset_unicode'),
    ])]
    public string $charset = '';

    #[Textarea(new Translatable('routes_scheme_replace'), note: new Translatable('routes_scheme_replace_note'), rows: 3)]
    public string $replace = '';

    #[Number(new Translatable('routes_scheme_max'), note: new Translatable('routes_scheme_max_note'), min: 0, max: 200)]
    public int $maxLength = 0;

    #[Fieldset(new Translatable('routes_scheme_change'))]
    #[Checkbox(new Translatable('routes_scheme_redirects'), note: new Translatable('routes_scheme_redirects_note'))]
    public bool $redirects = true;

    /** Does the domain use yrewrite's scheme unchanged? */
    public function inherits(): bool
    {
        return '' === $this->suffix && '' === $this->categorySuffix && 'full' === $this->path && '' === trim($this->languages)
            && '' === $this->firstArticle && '' === $this->charset && '' === trim($this->replace) && 0 === $this->maxLength;
    }

    /** @return array<string, string> language code => path segment ('' hides it) */
    public function languageSegments(): array
    {
        return self::pairs($this->languages);
    }

    /** @return array<string, string> search => replacement */
    public function replacements(): array
    {
        return self::pairs($this->replace, false);
    }

    /** @return array<string, string> */
    private static function pairs(string $text, bool $trimValue = true): array
    {
        $out = [];
        foreach ((array) preg_split('~\R~', $text) as $line) {
            $line = (string) $line;
            if (!str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if ('' !== $key) {
                $out[$key] = $trimValue ? trim(trim($value), '/') : trim($value);
            }
        }

        return $out;
    }
}
