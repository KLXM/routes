<?php

namespace Klxm\Routes;

/**
 * Base class for the settings of a domain from code, see {@see Attribute\AsRoutesDomain}. Only {@see settings()} is
 * required; a section whose method the class overrides is fixed in the backend.
 */
abstract class DomainDefinition
{
    abstract public function settings(DomainSettings $s): void;

    /** URL scheme, see {@see SchemeSettings} */
    public function scheme(SchemeSettings $s): void {}

    /** Favicon, app icon and web app, see {@see AppSettings} */
    public function app(AppSettings $s): void {}

    /** Name of the web app in a language */
    public function appLanguage(AppLanguage $s, int $languageId): void {}
}
