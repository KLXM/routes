<?php

namespace Klxm\Routes\Attribute;

use Attribute;
use Klxm\Routes\LinkScheme;

/**
 * Registers a link scheme ({@see LinkScheme}) – `detail://seite/12` resolves to an address. Link schemes
 * work in redirects, canonical fields, page redirects and editors.
 *
 *     #[AsRoutesLinkScheme('detail', 'Detailseite')]
 *     final class DetailLinks extends LinkScheme
 *     {
 *         public function url(string $value, int $languageId): ?string { … }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsRoutesLinkScheme
{
    public function __construct(
        /** Scheme without „://“: lowercase letters, digits, „-“ */
        public string $scheme,
        public string $label = '',
    ) {}
}
