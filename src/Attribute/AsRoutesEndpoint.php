<?php

namespace Klxm\Routes\Attribute;

use Attribute;

/**
 * Custom URL answered before the pages – on a static method
 * `fn (string $path, string $rest): void` that ends the request itself (otherwise it continues with the pages).
 *
 *     #[AsRoutesEndpoint('/feed.json')]            exactly this path
 *     #[AsRoutesEndpoint('/proxy/*')]              prefix, the rest comes as $rest
 *     #[AsRoutesEndpoint('/mcp', param: 'mcp')]    path or parameter ?mcp=…
 *     #[AsRoutesEndpoint('/live', early: true)]    even before the redirect of alias domains (services like SSE)
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class AsRoutesEndpoint
{
    public function __construct(
        public string $path,
        public bool $early = false,
        public ?string $param = null,
    ) {}
}
