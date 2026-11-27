<?php

namespace Klxm\Routes;

/**
 * Routing settings, set by the project (like the core's policies) – in Project::configure():
 *
 *     Router::$config = new RoutingConfig(format: UrlFormat::html());
 *
 * Without them the defaults apply (URLs without suffix, cache on).
 */
final readonly class RoutingConfig
{
    /**
     * @param UrlFormat $format Suffix of the URLs (none, „/“, „.html“, mixed, custom); any other spelling redirects with 301
     * @param bool $cache Keep the URLs of pages and sources cached as a PHP file (otherwise from the database per request)
     * @param string $redirectBy Header X-Redirect-By on redirects ('' = none)
     * @param bool $enabled false = routing stays out entirely (e.g. when yrewrite handles the URLs)
     * @param bool $mediaUrls short addresses for the Media Manager: /media/{typ}/{datei}
     * @param SlugRules $slugs how names become slugs per language (transliteration, unicode, replacements)
     * @param bool $sso share the backend login across all domains of the installation ({@see Sso})
     */
    public function __construct(
        public UrlFormat $format = new UrlFormat(),
        public bool $cache = true,
        public string $redirectBy = 'REDAXO',
        public bool $enabled = true,
        public bool $mediaUrls = true,
        public bool $sso = true,
        public SlugRules $slugs = new SlugRules(),
    ) {}
}
