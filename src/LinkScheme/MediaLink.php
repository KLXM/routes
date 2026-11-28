<?php

namespace Klxm\Routes\LinkScheme;

use Klxm\Routes\Attribute\AsRoutesLinkScheme;
use Klxm\Routes\LinkScheme;
use Override;
use Redaxo\Core\MediaPool\Media;

use function str_replace;

/** media://datei.pdf – a file of the media pool */
#[AsRoutesLinkScheme('media', 'Datei')]
final class MediaLink extends LinkScheme
{
    #[Override]
    public function url(string $value, int $languageId): ?string
    {
        $media = Media::get($value);

        return null !== $media ? str_replace('./', '/', $media->getUrl()) : null;
    }
}
