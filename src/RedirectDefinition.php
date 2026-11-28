<?php

namespace Klxm\Routes;

/**
 * Base class for redirects from code, see {@see Attribute\AsRoutesRedirects}.
 */
abstract class RedirectDefinition
{
    /**
     * Rules: source (path, optionally ?query or * at the end), target (link scheme, path or address), code (301, 302,
     * 303, 307, 308, 410; default 301), site ('' = all), keepQuery (default true).
     *
     * @return iterable<array{source: string, target?: string, code?: int, site?: string, keepQuery?: bool}>
     */
    abstract public function rules(): iterable;
}
