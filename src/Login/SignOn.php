<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Login;

use Psr\Log\LoggerInterface;
use Sritterkh\OpenIdConnect\AuthenticationResult;
use Sritterkh\WordPressChevalierSso\Configuration\Provider;
use Sritterkh\WordPressChevalierSso\Session\SessionState;
use Sritterkh\WordPressChevalierSso\Session\SessionStore;
use WP_Error;
use WP_User;

\defined('ABSPATH') || exit;

/**
 * Signs in the WordPress user of a validated authentication: provisions the user, creates the session with the
 * authentication state, and fires "wp_login" like a password login.
 *
 * The "authenticate" filter is not used on purpose: plugins hooked into it (CAPTCHAs, password policies) check the
 * login form, which does not take part in an OpenID Connect login. Plugins can refuse logins with the filters
 * "chevalier_sso_pre_provision" (before any change) and "chevalier_sso_authenticate" instead.
 */
final class SignOn
{
    public function __construct(
        private readonly UserProvisioner $provisioner,
        private readonly SessionStore $sessions,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @throws ProvisioningException
     */
    public function signOn(Provider $provider, AuthenticationResult $result): WP_User
    {
        /**
         * Filters whether a validated authentication may sign in, before a user is created or updated. Return a
         * WP_Error to refuse the login; nothing is changed then. Decisions on claims belong here.
         *
         * @param true|WP_Error        $allowed
         * @param Provider             $provider
         * @param AuthenticationResult $result   the validated authentication (ID token, claims, tokens)
         */
        $allowed = apply_filters('chevalier_sso_pre_provision', true, $provider, $result);
        if ($allowed !== true) {
            $message = $allowed instanceof WP_Error ? $allowed->get_error_message() : 'refused by a filter';
            $this->logger->notice('A login with provider "{provider}" was refused before provisioning: {message}', ['provider' => $provider->identifier, 'message' => $message]);

            throw ProvisioningException::notAllowed(esc_html($message));
        }

        $provisioned = $this->provisioner->provision($provider, $result);
        $user = $provisioned->user;

        /**
         * Filters the user signed in with OpenID Connect. Return a WP_Error to refuse the login. A user created by
         * this login is removed again; updates of an existing user's profile and roles remain (refuse those logins
         * with "chevalier_sso_pre_provision").
         *
         * @param WP_User|WP_Error     $user
         * @param Provider             $provider
         * @param AuthenticationResult $result   the validated authentication (ID token, claims, tokens)
         */
        $allowed = apply_filters('chevalier_sso_authenticate', $user, $provider, $result);
        if (!$allowed instanceof WP_User || $allowed->ID !== $user->ID) {
            $message = $allowed instanceof WP_Error ? $allowed->get_error_message() : 'refused by a filter';
            $this->logger->notice('The login of user {user} with provider "{provider}" was refused: {message}', ['user' => $user->ID, 'provider' => $provider->identifier, 'message' => $message]);
            if ($provisioned->created) {
                $this->provisioner->remove($user);
            }

            throw ProvisioningException::notAllowed(esc_html($message));
        }

        /**
         * Filters whether the login is remembered (a persistent cookie for 14 days instead of a session cookie).
         *
         * @param bool     $remember
         * @param WP_User  $user
         * @param Provider $provider
         */
        $remember = apply_filters('chevalier_sso_remember', false, $user, $provider) === true;

        $this->sessions->attachWhile($user->ID, SessionState::fromResult($provider, $result), static function () use ($user, $remember): void {
            wp_set_auth_cookie($user->ID, $remember);
        });
        wp_set_current_user($user->ID);

        /** This action is documented in wp-includes/user.php */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core action of a login, as wp_signon() fires it
        do_action('wp_login', $user->user_login, $user);

        /**
         * Fires after a user signed in with OpenID Connect.
         *
         * @param WP_User              $user
         * @param Provider             $provider
         * @param AuthenticationResult $result
         */
        do_action('chevalier_sso_login', $user, $provider, $result);

        return $user;
    }

    /**
     * Where to go after the login, as wp-login.php decides it (including the filter "login_redirect").
     *
     * @param string $requested the validated "redirect_to" of the login, or empty
     */
    public static function redirectTarget(WP_User $user, string $requested): string
    {
        $target = $requested !== '' ? $requested : admin_url();

        /** This filter is documented in wp-login.php */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core filter, as wp-login.php applies it
        $target = apply_filters('login_redirect', $target, $requested, $user);
        $target = \is_string($target) ? $target : admin_url();
        if ($target === '' || $target === 'wp-admin/' || $target === admin_url()) {
            if (!$user->has_cap('edit_posts')) {
                $target = $user->has_cap('read') ? admin_url('profile.php') : home_url();
            }
        }

        return wp_validate_redirect($target, admin_url());
    }
}
