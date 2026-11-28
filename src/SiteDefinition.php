<?php

namespace Klxm\Routes;

/**
 * Base class for websites from code, see {@see AsRoutesSite}.
 *
 * `config()` returns: root (page ID, 0 = main website), single, mirror, notfound, languages (list of IDs, first =
 * default), domains (host => options role, languages (list of IDs, the first without prefix) or language, https – or just the host) and settings ({@see SiteSettings}).
 */
abstract class SiteDefinition
{
    /** @return array<string, mixed> */
    abstract public function config(): array;
}
