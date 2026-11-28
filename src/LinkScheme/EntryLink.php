<?php

namespace Klxm\Routes\LinkScheme;

use Klxm\Routes\Attribute\AsRoutesLinkScheme;
use Klxm\Routes\LinkScheme;
use Klxm\Routes\Router;
use Klxm\Routes\RouteSource;
use Override;

use function preg_match;

/** route://source/ID[@language] – an entry of a source ({@see RouteSource}) */
#[AsRoutesLinkScheme('route', 'Eintrag')]
final class EntryLink extends LinkScheme
{
    #[Override]
    public function url(string $value, int $languageId): ?string
    {
        if (!preg_match('~^([^/]+)/([^@#]+)(?:@(\d+))?(#[\w-]+)?$~', $value, $m)) {
            return null;
        }
        $url = Router::urlFor($m[1], $m[2], '' !== ($m[3] ?? '') ? (int) $m[3] : $languageId);

        return '' !== $url ? $url . ($m[4] ?? '') : null;
    }
}
