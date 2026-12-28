<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use RuntimeException;

/**
 * Thrown instead of the exit after a redirect of an admin action, so tests can follow it.
 */
final class RedirectException extends RuntimeException
{
    public function __construct(public readonly string $location)
    {
        parent::__construct('Redirect to ' . $location);
    }
}
