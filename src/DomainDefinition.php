<?php

namespace Klxm\Routes;

/** Base class for the settings of a domain from code, see {@see Attribute\AsRoutesDomain} */
abstract class DomainDefinition
{
    abstract public function settings(DomainSettings $s): void;
}
