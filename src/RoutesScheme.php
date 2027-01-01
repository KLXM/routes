<?php

namespace Klxm\Routes;

use Override;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleSlice;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\StructureElement;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\Scheme;

use function array_keys;
use function array_map;
use function iconv;
use function in_array;
use function mb_strlen;
use function mb_strrpos;
use function mb_strtolower;
use function mb_substr;
use function preg_replace;
use function rtrim;
use function str_replace;
use function strlen;
use function strtolower;
use function trim;

/**
 * URL scheme per domain from the backend ({@see SchemeSettings}). Domains without settings go to the scheme that was set
 * before (yrewrite's or one of another addon) – routes only decorates it.
 *
 * @internal set by RoutesAddon::boot()
 */
final class RoutesScheme extends Scheme
{
    /** Domain whose slug rules {@see normalize()} uses (yrewrite passes no domain there) */
    private ?Domain $current = null;

    public function __construct(
        private readonly Scheme $inner,
    ) {}

    public function inner(): Scheme
    {
        return $this->inner;
    }

    #[Override]
    public function getSuffix(): string
    {
        return $this->inner->getSuffix();
    }

    #[Override]
    public function setSuffix(string $suffix): void
    {
        $this->inner->setSuffix($suffix);
    }

    #[Override]
    public function getClang(int $clang, Domain $domain): string
    {
        $s = self::settings($domain);
        if (null === $s) {
            return $this->inner->getClang($clang, $domain);
        }
        if ($domain->isStartClangHidden() && $clang === $domain->getStartClang()) {
            return '';
        }
        $code = Language::require($clang)->code;
        $segments = $s->languageSegments();
        if (isset($segments[$code])) {
            return '' === $segments[$code] ? '' : '/' . $segments[$code];
        }
        $this->current = $domain;

        return '/' . $this->normalize($code, $clang);
    }

    #[Override]
    public function appendCategory(string $path, Category $cat, Domain $domain): string
    {
        $s = self::settings($domain);
        if (null === $s) {
            return $this->inner->appendCategory($path, $cat, $domain);
        }
        $this->current = $domain;
        if ('full' !== $s->path) {
            // every category directly below the language (flat and category keep one level)
            $path = $this->getClang($cat->languageId, $domain);
        }

        return $path . '/' . $this->normalize($cat->name, $cat->languageId);
    }

    #[Override]
    public function appendArticle(string $path, Article $art, Domain $domain): string
    {
        $s = self::settings($domain);
        if (null === $s) {
            return $this->inner->appendArticle($path, $art, $domain);
        }
        $this->current = $domain;
        if ($art->isStartArticle() && $domain->getMountId() !== $art->id) {
            return $path . self::suffix($s, true, $this->inner);
        }
        if ('flat' === $s->path) {
            $path = $this->getClang($art->languageId, $domain);
        }

        return $path . '/' . $this->normalize($art->name, $art->languageId) . self::suffix($s, false, $this->inner);
    }

    #[Override]
    public function getCustomUrl(Article $art, Domain $domain): string|false
    {
        $s = self::settings($domain);
        if (null === $s) {
            return $this->inner->getCustomUrl($art, $domain);
        }
        if ($domain->getStartId() === $art->id) {
            if (!$domain->isStartClangAuto() && $domain->getStartClang() === $art->languageId) {
                return '/';
            }
            $clang = $this->getClang($art->languageId, $domain);

            return '' === $clang ? '/' : $clang . self::suffix($s, true, $this->inner);
        }

        return $this->inner->getCustomUrl($art, $domain);
    }

    #[Override]
    public function getRedirection(Article $art, Domain $domain): StructureElement|false
    {
        $s = self::settings($domain);
        $inner = $this->inner->getRedirection($art, $domain);
        if (null === $s || false !== $inner || '' === $s->firstArticle || !$art->isStartArticle()
            || in_array($art->id, [$domain->getStartId(), $domain->getMountId(), $domain->getNotfoundId()], true)) {
            return $inner;
        }
        if ('empty' === $s->firstArticle && null !== ArticleSlice::getFirstSliceForArticle($art->id, $art->languageId)) {
            return false;
        }
        $category = $art->getCategory();
        foreach ($category?->getArticles(true) ?? [] as $child) {
            if (!$child->isStartArticle()) {
                return $child;
            }
        }
        foreach ($category?->getChildren(true) ?? [] as $child) {
            return $child;
        }

        return false;
    }

    /** Old forms of an address: other endings lead to the page as well (with a redirect by yrewrite) */
    #[Override]
    public function getAlternativeCandidates(string $path, Domain $domain): array|string|null
    {
        $s = self::settings($domain);
        if (null === $s) {
            return $this->inner->getAlternativeCandidates($path, $domain);
        }
        $base = rtrim((string) preg_replace('~\.html?$~', '', $path), '/');
        if ('' === $base) {
            return null;
        }
        $out = [];
        foreach ([self::suffix($s, false, $this->inner), self::suffix($s, true, $this->inner)] as $suffix) {
            $try = $base . $suffix;
            if ($try !== $path && !in_array($try, $out, true)) {
                $out[] = $try;
            }
        }

        return [] === $out ? null : $out;
    }

    #[Override]
    public function normalize(string $string, int $clang = 1): string
    {
        $s = null !== $this->current ? self::settings($this->current) : null;
        if (null === $s) {
            return $this->inner->normalize($string, $clang);
        }
        $replace = $s->replacements();
        if ([] !== $replace) {
            // words and signs of the editors: "& = und" turns "Tom & Jerry" into "Tom und Jerry"
            $string = str_replace(array_keys($replace), array_map(static fn (string $r): string => '' === $r ? ' ' : ' ' . $r . ' ', $replace), $string);
        }
        $slug = match ($s->charset) {
            'unicode' => mb_strtolower(trim((string) preg_replace('/[^\p{L&}\p{Lo}\p{M}\p{N}\p{Sc}]+/u', '-', str_replace(["'", '’', 'ʻ'], '', $string)), '-')),
            'ascii' => self::ascii($string, $this->inner, $clang),
            default => $this->inner->normalize($string, $clang),
        };
        if ($s->maxLength > 0 && mb_strlen($slug) > $s->maxLength) {
            $cut = mb_substr($slug, 0, $s->maxLength);
            $dash = mb_strrpos($cut, '-');
            $slug = rtrim(false !== $dash && $dash > $s->maxLength / 2 ? mb_substr($cut, 0, $dash) : $cut, '-');
        }

        return $slug;
    }

    /** Settings of a domain or null if it keeps the scheme from before */
    public static function settings(Domain $domain): ?SchemeSettings
    {
        $s = Settings::scheme($domain->getName());

        return $s->inherits() ? null : $s;
    }

    private static function suffix(SchemeSettings $s, bool $category, Scheme $inner): string
    {
        $value = $category && '' !== $s->categorySuffix ? $s->categorySuffix : $s->suffix;

        return match ($value) {
            '' => $inner->getSuffix(),
            'none' => '',
            default => $value,
        };
    }

    /** yrewrite's ASCII rules even where its unicode setting is on */
    private static function ascii(string $string, Scheme $inner, int $clang): string
    {
        $slug = $inner->normalize($string, $clang);
        if (strlen($slug) === mb_strlen($slug)) {
            return $slug;
        }
        $slug = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $slug));

        return trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower($slug)), '-');
    }
}
