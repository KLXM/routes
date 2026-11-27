<?php

namespace Klxm\Routes;

/**
 * Role of a domain ({@see Domain}).
 */
enum DomainRole: string
{
    /** Canonical address of a website (optionally of one language) */
    case Primary = 'primary';
    /** Served without redirect, the primary domain stays canonical (stage, local development) */
    case Variant = 'variant';
    /** Redirects with 301 to the primary domain, keeping the path */
    case Alias = 'alias';
}
