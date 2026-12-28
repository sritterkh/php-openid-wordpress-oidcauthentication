<?php

/**
 * Removes the plugin's settings, its user meta (linked identities) and cached data when the plugin is deleted.
 */

declare(strict_types=1);

use Sritterkh\WordPressOidcAuthentication\Plugin;

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/oidcauthentication.php';

if (class_exists(Plugin::class)) {
    Plugin::uninstall();
}
