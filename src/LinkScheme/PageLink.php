<?php

namespace Klxm\Routes\LinkScheme;

use Klxm\Routes\Attribute\AsRoutesLinkScheme;
use Klxm\Routes\LinkScheme;
use Override;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;

use function preg_match;

/** redaxo://ID[@language][#anchor] – a page, following renaming and moving */
#[AsRoutesLinkScheme('redaxo', 'Seite')]
final class PageLink extends LinkScheme
{
    #[Override]
    public function url(string $value, int $languageId): ?string
    {
        if (!preg_match('~^(\d+)(?:@(\d+))?(#[\w-]+)?$~', $value, $m)) {
            return null;
        }
        $lang = '' !== ($m[2] ?? '') ? (int) $m[2] : $languageId;
        $a = Article::get((int) $m[1], $lang);

        return $a && $a->isOnline() ? Url::article($a->id, $lang) . ($m[3] ?? '') : null;
    }
}
