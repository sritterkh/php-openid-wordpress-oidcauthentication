<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

use Closure;
use Sritterkh\WordPressOidcAuthentication\Configuration\PasswordLogin;
use Sritterkh\WordPressOidcAuthentication\Configuration\PluginSettings;
use WP_Error;
use WP_User;

\defined('ABSPATH') || exit;

/**
 * Refuses password logins and password resets for users who must sign in with a provider.
 *
 * Application passwords (REST API, XML-RPC) are not affected. The constant OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN
 * (wp-config.php) allows password logins again, e.g. when the provider is unavailable.
 */
final class PasswordLoginPolicy
{
    public const BREAK_GLASS_CONSTANT = 'OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN';

    /**
     * @param Closure(): PluginSettings $settings
     */
    public function __construct(
        private readonly Closure $settings,
        private readonly IdentityRepository $identities,
    ) {}

    public function isDisabledFor(WP_User $user): bool
    {
        if (self::breakGlass()) {
            return false;
        }
        $settings = ($this->settings)();

        return match ($settings->passwordLogin) {
            PasswordLogin::Allowed => false,
            PasswordLogin::Disabled => true,
            PasswordLogin::DisabledForLinkedUsers => $this->identities->isLinked($user->ID),
            PasswordLogin::DisabledForRoles => array_intersect($user->roles, $settings->passwordLoginRoles) !== [],
        };
    }

    /**
     * Whether the password form is hidden on the login page: nobody may use it.
     */
    public function hidesPasswordForm(): bool
    {
        return !self::breakGlass() && ($this->settings)()->passwordLogin === PasswordLogin::Disabled;
    }

    /**
     * Filter "wp_authenticate_user" (password logins only).
     */
    public function authenticate(mixed $user): mixed
    {
        if ($user instanceof WP_User && $this->isDisabledFor($user)) {
            return new WP_Error('oidcauthentication_password_login_disabled', __('Please sign in with your organisation’s login provider; signing in with a password is disabled for your account.', 'oidcauthentication'));
        }

        return $user;
    }

    /**
     * Filter "allow_password_reset".
     */
    public function allowPasswordReset(mixed $allow, mixed $userId): mixed
    {
        $user = is_numeric($userId) ? get_userdata((int) $userId) : false;

        return $user instanceof WP_User && $this->isDisabledFor($user) ? false : $allow;
    }

    private static function breakGlass(): bool
    {
        return \defined(self::BREAK_GLASS_CONSTANT) && \constant(self::BREAK_GLASS_CONSTANT) === true;
    }
}
