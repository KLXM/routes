<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Site;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * No page for the address (404) or gone (410): the subject is the page shown – the website's 404 page or the system's.
 * Return another page ID, e.g. a search page with suggestions.
 *
 * @extends ExtensionPoint<int>
 */
final class NotFound extends ExtensionPoint
{
    public function __construct(
        int $articleId,
        public readonly Site $site,
        public readonly int $languageId,
        /** HTTP status, e.g. "404" or "410 Gone" */
        public readonly string $status,
    ) {
        parent::__construct(self::class, $articleId);
    }
}
