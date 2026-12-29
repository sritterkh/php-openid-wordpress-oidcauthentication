<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

use Closure;
use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Http\EndpointController;
use Sritterkh\WordPressOidcAuthentication\Http\Endpoints;
use WP_Error;

\defined('ABSPATH') || exit;

/**
 * The login buttons (login page, shortcode "oidcauthentication_login", template function) and the error messages
 * on the login page.
 */
final class LoginForm
{
    /**
     * @param Closure(): ProviderRepository $providers
     */
    public function __construct(
        private readonly Closure $providers,
        private readonly Endpoints $endpoints,
        private readonly PasswordLoginPolicy $passwordLogin,
        private readonly string $assetsUrl,
    ) {}

    /**
     * @param list<string>|null $only identifiers of the providers to show; null: all shown on the login form
     */
    public function buttons(?string $redirectTo = null, ?array $only = null): string
    {
        $providers = array_filter(
            ($this->providers)()->enabled(),
            static fn(Provider $provider): bool => $only === null ? $provider->showOnLoginForm : \in_array($provider->identifier, $only, true),
        );
        if ($providers === []) {
            return '';
        }

        $html = '';
        foreach ($providers as $provider) {
            $html .= \sprintf(
                '<a class="button button-large oidcauthentication-button oidcauthentication-button--%1$s" href="%2$s"><img src="%3$s" alt="" width="20" height="20"> <span>%4$s</span></a>',
                esc_attr($provider->type->value),
                esc_url($this->endpoints->loginUrl($provider, $redirectTo)),
                esc_url($this->assetsUrl . 'icons/' . $provider->type->icon()),
                esc_html($provider->buttonLabel),
            );
        }

        return '<div class="oidcauthentication-buttons">' . $html . '</div>';
    }

    /**
     * Action "login_form": the buttons of the providers shown on the login form.
     */
    public function renderOnLoginForm(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the target is validated when the login starts
        $redirectTo = isset($_REQUEST['redirect_to']) && \is_string($_REQUEST['redirect_to']) ? sanitize_url(wp_unslash($_REQUEST['redirect_to'])) : null;
        $buttons = $this->buttons($redirectTo);
        if ($buttons === '') {
            return;
        }
        if (!$this->passwordLogin->hidesPasswordForm()) {
            echo '<p class="oidcauthentication-separator"><span>' . esc_html__('or', 'oidcauthentication') . '</span></p>';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in buttons()
        echo $buttons;
    }

    /**
     * Shortcode "[oidcauthentication_login provider="company" redirect_to="/members/"]": buttons for visitors who
     * are not logged in.
     *
     * @param array<array-key, mixed>|string $attributes
     */
    public function shortcode(array|string $attributes): string
    {
        if (is_user_logged_in()) {
            return '';
        }
        $attributes = shortcode_atts(['provider' => '', 'redirect_to' => ''], \is_array($attributes) ? $attributes : [], 'oidcauthentication_login');
        $only = \is_string($attributes['provider']) && $attributes['provider'] !== '' ? array_values(array_filter(array_map('trim', explode(',', $attributes['provider'])), static fn(string $identifier): bool => $identifier !== '')) : null;
        $redirectTo = \is_string($attributes['redirect_to']) && $attributes['redirect_to'] !== '' ? $attributes['redirect_to'] : self::currentUrl();

        return $this->buttons($redirectTo, $only);
    }

    /**
     * Filter "wp_login_errors": the error of a failed login with a provider.
     */
    public function loginErrors(mixed $errors): mixed
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects a message
        $code = isset($_GET[EndpointController::ERROR_PARAMETER]) && \is_string($_GET[EndpointController::ERROR_PARAMETER]) ? (string) preg_replace('/[^a-z0-9._-]/', '', strtolower(sanitize_text_field(wp_unslash($_GET[EndpointController::ERROR_PARAMETER])))) : '';
        if ($code === '' || !$errors instanceof WP_Error) {
            return $errors;
        }
        $errors->add('oidcauthentication_' . $code, self::message($code));

        return $errors;
    }

    /**
     * Action "login_enqueue_scripts".
     */
    public function enqueueStyles(string $version): void
    {
        wp_enqueue_style('oidcauthentication-login', $this->assetsUrl . 'login.css', [], $version);
    }

    /**
     * Filter "login_body_class".
     *
     * @param array<array-key, mixed> $classes
     *
     * @return array<array-key, mixed>
     */
    public function bodyClass(array $classes): array
    {
        if ($this->passwordLogin->hidesPasswordForm() && ($this->providers)()->enabled() !== []) {
            $classes[] = 'oidcauthentication-password-disabled';
        }

        return $classes;
    }

    public static function message(string $code): string
    {
        return match ($code) {
            ProvisioningException::ACCESS_DENIED => __('Your account at the login provider does not have access to this site. Please contact the site administrator if you need access.', 'oidcauthentication'),
            ProvisioningException::USER_NOT_LINKED => __('Your account at the login provider is not linked to a user of this site. Please contact the site administrator.', 'oidcauthentication'),
            ProvisioningException::USER_NOT_ALLOWED => __('You are not allowed to sign in to this site.', 'oidcauthentication'),
            ProvisioningException::USER_NOT_CREATED => __('No user account could be created for you. Please contact the site administrator.', 'oidcauthentication'),
            'protocol.access_denied' => __('The sign-in was cancelled.', 'oidcauthentication'),
            'transaction.not_found', 'transaction.expired' => __('The sign-in took too long or was started in another browser. Please try again.', 'oidcauthentication'),
            /* translators: %s: error code, for the site administrator */
            default => \sprintf(__('Signing in with the login provider failed. Please try again. (%s)', 'oidcauthentication'), $code),
        };
    }

    private static function currentUrl(): string
    {
        $uri = isset($_SERVER['REQUEST_URI']) && \is_string($_SERVER['REQUEST_URI']) ? sanitize_url(wp_unslash($_SERVER['REQUEST_URI'])) : '/';

        return home_url($uri);
    }
}
