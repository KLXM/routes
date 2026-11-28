<?php

namespace Klxm\Routes;

/**
 * A link scheme, see {@see Attribute\AsRoutesLinkScheme}. Built in: `redaxo://ID[@language][#anchor]` (page),
 * `route://source/ID[@language]` (entry of a source), `media://datei.pdf` (media pool).
 */
abstract class LinkScheme
{
    /**
     * Address for the part after „scheme://“ – relative or absolute; null = doesn't exist (no redirect, link removed).
     *
     * @param int $languageId language of the context (requested page)
     */
    abstract public function url(string $value, int $languageId): ?string;
}
