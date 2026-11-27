<?php

namespace Klxm\Routes;

use function in_array;

/**
 * A domain of a website ({@see Sites}).
 */
final readonly class Domain
{
    /**
     * @param string $site key of the website
     * @param list<int> $languages languages served on this domain, the first without prefix (e.g. example.ch → German and
     *     French, example.com → English); empty = all languages of the website (default language without prefix)
     * @param bool $https redirect http to https (never for local hosts)
     */
    public function __construct(
        public string $host,
        public string $site = Site::MAIN,
        public DomainRole $role = DomainRole::Primary,
        public array $languages = [],
        public bool $https = false,
        public int $id = 0,
    ) {}

    /** Does the domain serve this language? */
    public function serves(int $languageId): bool
    {
        return [] === $this->languages || in_array($languageId, $this->languages, true);
    }

    /** Language without prefix on this domain – null: the website's default language */
    public function defaultLanguage(): ?int
    {
        return $this->languages[0] ?? null;
    }
}
