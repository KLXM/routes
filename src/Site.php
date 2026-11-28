<?php

namespace Klxm\Routes;

use Redaxo\Core\Language\Language;

use function in_array;

/**
 * A website of the installation: start point in the page tree, languages, own 404 page and settings.
 *
 * The main website (key {@see self::MAIN}, root 0) has every page that belongs to no other website. Another website
 * owns its start point and the pages below (`single`: only the start point – a landing page). With canonical
 * `main` it only mirrors its pages under its domain; they stay canonical on the main website.
 */
final readonly class Site
{
    public const string MAIN = 'main';

    /**
     * @param list<int> $languages languages of the website, the first is the default language without prefix; empty = all
     * @param class-string<SiteDefinition>|null $class class if the website comes from code ({@see AsRoutesSite})
     */
    public function __construct(
        public string $key,
        public string $name,
        public int $root = 0,
        public bool $single = false,
        public bool $mirror = false,
        public ?int $notFound = null,
        public array $languages = [],
        public SiteSettings $settings = new SiteSettings(),
        public ?string $class = null,
    ) {}

    public function isMain(): bool
    {
        return self::MAIN === $this->key;
    }

    /** Does the website come from code (read-only in interfaces)? */
    public function isCode(): bool
    {
        return null !== $this->class;
    }

    /** Language without prefix */
    public function defaultLanguage(): int
    {
        foreach ($this->languages as $id) {
            if (Language::exists($id)) {
                return $id;
            }
        }

        return Language::getStartId();
    }

    public function hasLanguage(int $languageId): bool
    {
        return [] === $this->languages ? Language::exists($languageId) : in_array($languageId, $this->languages, true);
    }

    /** @return list<int> */
    public function languageIds(): array
    {
        $out = [];
        foreach (Language::getAll() as $l) {
            if ($this->hasLanguage($l->id)) {
                $out[] = $l->id;
            }
        }
        // default language first
        usort($out, fn (int $a, int $b): int => ($b === $this->defaultLanguage()) <=> ($a === $this->defaultLanguage()));

        return $out;
    }
}
