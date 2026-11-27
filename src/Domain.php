<?php

namespace Klxm\Routes;

/**
 * A domain of a website ({@see Domains}).
 */
final readonly class Domain
{
    /**
     * @param string $site key of the website
     * @param int|null $languageId only this language, without prefix (e.g. example.com → English); null = all languages of the website
     * @param bool $https redirect http to https (never for local hosts)
     */
    public function __construct(
        public string $host,
        public string $site = Site::MAIN,
        public DomainRole $role = DomainRole::Primary,
        public ?int $languageId = null,
        public bool $https = false,
        public int $id = 0,
    ) {}
}
