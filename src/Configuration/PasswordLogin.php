<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

\defined('ABSPATH') || exit;

/**
 * Who may still sign in with a password.
 */
enum PasswordLogin: string
{
    case Allowed = 'allowed';

    /** Users linked to a provider identity must use the provider. */
    case DisabledForLinkedUsers = 'disabled_for_linked_users';

    /** Users with one of the configured roles must use a provider. */
    case DisabledForRoles = 'disabled_for_roles';

    /** Nobody signs in with a password (break glass: the constant OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN). */
    case Disabled = 'disabled';
}
