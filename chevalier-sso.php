<?php

/**
 * Plugin Name:       Chevalier SSO for OpenID Connect
 * Plugin URI:        https://github.com/sritterkh/php-openid/tree/main/packages/wordpress-chevalier-sso
 * Description:       Complete, secure-by-default single sign-on for OpenID Connect: PKCE, PAR, DPoP, logout and provisioning, with a security grade per provider.
 * Version:           1.0.0-dev
 * Requires at least: 6.8
 * Requires PHP:      8.4
 * Author:            Steffen Ritter
 * Author URI:        https://github.com/sritterkh
 * License:           MIT
 * License URI:       https://opensource.org/license/mit
 * Text Domain:       chevalier-sso
 * Domain Path:       /languages
 */

declare(strict_types=1);

use Sritterkh\WordPressChevalierSso\Plugin;

defined('ABSPATH') || exit;

if (!class_exists(Plugin::class)) {
    // Release archives contain a scoped vendor directory; Composer-managed sites autoload the plugin themselves.
    foreach ([__DIR__ . '/vendor/scoper-autoload.php', __DIR__ . '/vendor/autoload.php'] as $chevalier_sso_autoload) {
        if (is_readable($chevalier_sso_autoload)) {
            require_once $chevalier_sso_autoload;
            break;
        }
    }
    unset($chevalier_sso_autoload);
}

if (!class_exists(Plugin::class)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('Chevalier SSO is incomplete: its dependencies are missing. Install the release archive or run "composer install".', 'chevalier-sso')
            . '</p></div>';
    });

    return;
}

Plugin::boot(__FILE__);
