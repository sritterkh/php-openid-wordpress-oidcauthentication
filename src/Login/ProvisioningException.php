<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

use RuntimeException;

/**
 * No WordPress user can be signed in for a valid authentication. The code is shown to the user on the login page.
 */
final class ProvisioningException extends RuntimeException
{
    public const ACCESS_DENIED = 'access_denied';
    public const USER_NOT_LINKED = 'user_not_linked';
    public const USER_NOT_ALLOWED = 'user_not_allowed';
    public const USER_NOT_CREATED = 'user_not_created';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
