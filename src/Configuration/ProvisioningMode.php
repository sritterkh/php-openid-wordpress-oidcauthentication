<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

\defined('ABSPATH') || exit;

/**
 * Whether a provider may create WordPress users, link existing ones, or both.
 */
enum ProvisioningMode: string
{
    /** Users must have been linked before (by an administrator or by their verified e-mail address). */
    case Link = 'link';

    /** Unknown identities get a new user; existing users are never linked by e-mail address. */
    case Create = 'create';

    /** Linked users sign in; unknown identities are linked by verified e-mail address (if enabled) or get a new user. */
    case CreateAndLink = 'create_and_link';
}
