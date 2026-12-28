<?php

/**
 * Plugin Name:       OpenID Connect Authentication
 * Plugin URI:        https://github.com/sritterkh/php-oauth-oidc/tree/main/packages/wordpress-oidcauthentication
 * Description:       OpenID Connect login for WordPress: secure by default, with pushed authorization requests, security profiles, several providers, user provisioning and single logout.
 * Version:           1.0.0-dev
 * Requires at least: 6.8
 * Requires PHP:      8.4
 * Author:            php-oauth-oidc contributors
 * Author URI:        https://github.com/sritterkh/php-oauth-oidc
 * License:           MIT
 * License URI:       https://opensource.org/license/mit
 * Text Domain:       oidcauthentication
 * Domain Path:       /languages
 */

declare(strict_types=1);

use Sritterkh\WordPressOidcAuthentication\Plugin;

defined('ABSPATH') || exit;

if (!class_exists(Plugin::class)) {
    // Release archives contain a scoped vendor directory; Composer-managed sites autoload the plugin themselves.
    foreach ([__DIR__ . '/vendor/scoper-autoload.php', __DIR__ . '/vendor/autoload.php'] as $oidcauthentication_autoload) {
        if (is_readable($oidcauthentication_autoload)) {
            require_once $oidcauthentication_autoload;
            break;
        }
    }
    unset($oidcauthentication_autoload);
}

if (!class_exists(Plugin::class)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('OpenID Connect Authentication is incomplete: its dependencies are missing. Install the release archive or run "composer install".', 'oidcauthentication')
            . '</p></div>';
    });

    return;
}

Plugin::boot(__FILE__);
