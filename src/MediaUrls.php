<?php

namespace Klxm\Routes;

use Klxm\Routes\Attribute\AsRoutesEndpoint;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\MediaManager\ExtensionPoint\MediaManagerUrl;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\MediaManager\MediaTypeRegistry;

use function explode;
use function preg_match;
use function rawurlencode;

/**
 * Short addresses for the Media Manager: /media/{typ}/{datei}?buster=… instead of index.php?rex_media_type=…&rex_media_file=….
 * Original files stay at /media/{datei} (served by the web server). Switch off with RoutingConfig(mediaUrls: false).
 */
final class MediaUrls
{
    /** @internal */
    #[AsExtension]
    public static function url(MediaManagerUrl $ep): ?string
    {
        if (!Router::config()->enabled || !Router::config()->mediaUrls || !Core::isFrontend()) {
            return null;
        }

        return Router::base() . '/media/' . rawurlencode($ep->type) . '/' . rawurlencode($ep->fileName) . (null !== $ep->buster ? '?buster=' . $ep->buster : '');
    }

    /** @internal /media/{typ}/{datei} → Media Manager */
    #[AsRoutesEndpoint('/media/*', early: true)]
    public static function serve(string $path, string $rest): void
    {
        if (!Router::config()->mediaUrls || !preg_match('~^([a-z0-9_-]+)/([^/]+)$~i', $rest, $m) || !MediaTypeRegistry::has($m[1])) {
            return;
        }
        $r = Core::getRequest();
        $r->query->set('rex_media_type', $m[1]);
        $r->query->set('rex_media_file', explode('?', $m[2], 2)[0]);
        $_GET['rex_media_type'] = $m[1];
        $_GET['rex_media_file'] = explode('?', $m[2], 2)[0];
        MediaManager::init();
    }
}
