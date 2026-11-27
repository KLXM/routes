<?php

namespace Klxm\Routes;

use Normalizer;
use Redaxo\Core\Language\Language;

use function class_exists;
use function in_array;
use function mb_strtolower;
use function preg_replace;
use function strtolower;
use function strtr;
use function trim;

/**
 * How names become slugs, per language (code):
 *
 *     Router::$config = new RoutingConfig(slugs: new SlugRules([
 *         'de' => ['replace' => ['&' => 'und', '+' => 'plus']],
 *         'ru' => ['unicode' => true],              // мне-нравится-редакс instead of transliterated
 *     ]));
 *
 * Defaults: umlauts and accents transliterated (ä → ae, é → e), `&` per language (und, and, et, y, e, en), `+` → plus.
 * Languages with other scripts (Cyrillic, Greek, CJK, Arabic, Hebrew, Hindi, Thai …) keep their letters (unicode).
 */
final readonly class SlugRules
{
    /** Languages whose letters stay in the address by default */
    public const array UNICODE = ['ru', 'uk', 'bg', 'sr', 'mk', 'be', 'kk', 'el', 'zh', 'ja', 'ko', 'ar', 'fa', 'he', 'hi', 'th', 'ka', 'hy'];

    /** `&` per language */
    public const array AND = ['de' => 'und', 'en' => 'and', 'fr' => 'et', 'es' => 'y', 'it' => 'e', 'pt' => 'e', 'nl' => 'en', 'pl' => 'i', 'cs' => 'a', 'da' => 'og', 'sv' => 'och', 'nb' => 'og', 'fi' => 'ja', 'tr' => 've', 'hu' => 'es'];

    /** @param array<string, array{unicode?: bool, replace?: array<string, string>}> $languages language code => rules */
    public function __construct(
        public array $languages = [],
    ) {}

    public function slugify(string $s, ?int $languageId = null): string
    {
        $code = strtolower((string) (null !== $languageId ? Language::get($languageId)?->code : ''));
        $base = (string) preg_replace('~[-_].*$~', '', $code);
        $rules = $this->languages[$code] ?? $this->languages[$base] ?? [];
        $replace = ($rules['replace'] ?? []) + (isset(self::AND[$base]) ? ['&' => ' ' . self::AND[$base] . ' '] : []) + ['+' => ' plus ', '@' => ' at '];
        $s = mb_strtolower(trim(strip_tags($s)));
        $s = strtr($s, $replace);
        $s = strtr($s, ['’' => '', "'" => '', '´' => '', '`' => '', '"' => '']);
        if ($rules['unicode'] ?? in_array($base, self::UNICODE, true)) {
            $s = (string) preg_replace('~[^\p{L}\p{N}]+~u', '-', $s);

            return trim($s, '-') ?: ('de' === $base ? 'seite' : 'page');
        }
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        // other accents: é → e, ł → l, ø → o (intl, otherwise decomposed and marks removed)
        $s = class_exists(Normalizer::class) ? (string) preg_replace('~\p{Mn}+~u', '', (string) Normalizer::normalize($s, Normalizer::FORM_D)) : $s;
        $s = strtr($s, ['ł' => 'l', 'ø' => 'o', 'đ' => 'd', 'æ' => 'ae', 'œ' => 'oe', 'þ' => 'th']);
        $s = (string) preg_replace('~[^a-z0-9]+~', '-', $s);

        return trim($s, '-') ?: ('de' === $base ? 'seite' : 'page');
    }
}
