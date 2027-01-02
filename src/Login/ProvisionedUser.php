<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Login;

use WP_User;

\defined('ABSPATH') || exit;

/**
 * The user of a login, and whether the login created it (so a refused login can remove it again).
 */
final readonly class ProvisionedUser
{
    public function __construct(
        public WP_User $user,
        public bool $created,
    ) {}
}
