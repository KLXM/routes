<?php

namespace Klxm\Routes\ExtensionPoint;

use Klxm\Routes\Site;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * Sections of the llms.txt of a website before it is written – add, change, remove. A section: title => list of
 * ['title' => …, 'url' => …, 'description' => …, 'text' => … (llms-full.txt)].
 *
 * @extends ExtensionPoint<array<string, list<array{title: string, url: string, description?: string, text?: string}>>>
 */
final class LlmsTxt extends ExtensionPoint
{
    /** @param array<string, list<array{title: string, url: string, description?: string, text?: string}>> $sections */
    public function __construct(
        array $sections,
        public readonly Site $site,
        public readonly bool $full = false,
    ) {
        parent::__construct(self::class, $sections);
    }
}
