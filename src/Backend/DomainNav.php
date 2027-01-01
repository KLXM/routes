<?php

namespace Klxm\Routes\Backend;

use Klxm\Routes\Website;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Yakamara\YRewrite\Domain;

use function array_key_first;
use function count;
use function Redaxo\Core\View\escape;

/**
 * Domain switcher of the backend pages (buttons, only with more than one domain).
 *
 * @internal
 */
final class DomainNav
{
    /** @return array{string, Domain} name and domain of the request */
    public static function current(): array
    {
        $domains = Website::domains();
        $name = Request::get('domain', 'string', (string) array_key_first($domains));
        if (!isset($domains[$name])) {
            $name = (string) array_key_first($domains);
        }

        return [$name, $domains[$name]];
    }

    /** @param array<string, string|int> $params */
    public static function render(string $current, array $params = []): string
    {
        $domains = Website::domains();
        if (count($domains) < 2) {
            return '';
        }
        $nav = '';
        foreach ($domains as $key => $_) {
            $nav .= '<a class="rex-button" data-size="sm"' . ($key === $current ? ' data-variant="primary"' : '') . ' href="' . Url::currentBackendPage(['domain' => $key, ...$params]) . '">' . escape((string) $key) . '</a> ';
        }

        return '<p>' . $nav . '</p>';
    }
}
