<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

use RuntimeException;

\defined('ABSPATH') || exit;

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

    public static function accessDenied(): self
    {
        return new self(self::ACCESS_DENIED, 'The claims do not meet the access conditions of the provider.');
    }

    public static function notLinked(): self
    {
        return new self(self::USER_NOT_LINKED, 'The identity is not linked to a user, and the provider does not create users.');
    }

    /**
     * @param string $message escaped detail for the log
     */
    public static function notAllowed(string $message): self
    {
        return new self(self::USER_NOT_ALLOWED, $message);
    }

    /**
     * @param string $message escaped detail for the log
     */
    public static function notCreated(string $message): self
    {
        return new self(self::USER_NOT_CREATED, $message);
    }
}
