<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sritterkh\WordPressOidcAuthentication\Configuration\PasswordLogin;
use Sritterkh\WordPressOidcAuthentication\Configuration\PluginSettings;
use Sritterkh\WordPressOidcAuthentication\Login\LoginForm;
use Sritterkh\WordPressOidcAuthentication\Login\PasswordLoginPolicy;
use Sritterkh\WordPressOidcAuthentication\Plugin;
use WP_Error;
use WP_User;

#[CoversClass(LoginForm::class)]
#[CoversClass(PasswordLoginPolicy::class)]
#[CoversClass(PluginSettings::class)]
final class LoginFormTest extends IntegrationTestCase
{
    #[Test]
    public function theLoginFormShowsTheButtonsOfEnabledProviders(): void
    {
        $this->configureProviders([
            'company' => self::providerConfig(['type' => 'keycloak', 'button_label' => 'Sign in with <Company>']),
            'hidden' => self::providerConfig(['login_form' => false]),
            'off' => self::providerConfig(['enabled' => false]),
        ]);
        $_REQUEST['redirect_to'] = 'https://example.org/members/';

        ob_start();
        do_action('login_form');
        $html = (string) ob_get_clean();

        self::assertStringContainsString('action=oidcauthentication-login&#038;provider=company&#038;redirect_to=https%3A%2F%2Fexample.org%2Fmembers%2F', $html);
        self::assertStringContainsString('Sign in with &lt;Company&gt;', $html);
        self::assertStringContainsString('icons/keycloak.svg', $html);
        self::assertStringContainsString('oidcauthentication-separator', $html);
        self::assertStringNotContainsString('provider=hidden', $html);
        self::assertStringNotContainsString('provider=off', $html);
    }

    #[Test]
    public function theShortcodeShowsSelectedProvidersToVisitorsOnly(): void
    {
        $this->configureProviders(['company' => self::providerConfig(), 'hidden' => self::providerConfig(['login_form' => false])]);

        $html = do_shortcode('[oidcauthentication_login provider="hidden" redirect_to="/members/"]');
        self::assertStringContainsString('provider=hidden', $html);
        self::assertStringContainsString('redirect_to=%2Fmembers%2F', $html);
        self::assertStringNotContainsString('provider=company', $html);

        wp_set_current_user(1);
        self::assertSame('', do_shortcode('[oidcauthentication_login]'));
    }

    #[Test]
    public function errorsOfFailedLoginsAreShownOnTheLoginPage(): void
    {
        $_GET['oidcauthentication_error'] = 'user_not_linked';
        $errors = apply_filters('wp_login_errors', new WP_Error(), '');

        self::assertInstanceOf(WP_Error::class, $errors);
        self::assertStringContainsString('not linked', $errors->get_error_message('oidcauthentication_user_not_linked'));
        self::assertStringContainsString('(security.invalid_id_token)', LoginForm::message('security.invalid_id_token'));
    }

    #[Test]
    public function passwordLoginsCanBeDisabledForLinkedUsers(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $linked = wp_get_current_user();
        $other = self::user(wp_insert_user(['user_login' => 'bob', 'user_pass' => 'secret', 'user_email' => 'bob@example.org']));
        $this->settings(PasswordLogin::DisabledForLinkedUsers);

        self::assertInstanceOf(WP_Error::class, apply_filters('wp_authenticate_user', $linked, 'x'));
        self::assertSame($other, apply_filters('wp_authenticate_user', $other, 'x'));
        self::assertFalse(apply_filters('allow_password_reset', true, $linked->ID));
        self::assertTrue(apply_filters('allow_password_reset', true, $other->ID));
    }

    #[Test]
    public function passwordLoginsCanBeDisabledForRolesOrEverybody(): void
    {
        $editor = self::user(wp_insert_user(['user_login' => 'eve', 'user_pass' => 'secret', 'user_email' => 'eve@example.org', 'role' => 'editor']));
        $author = self::user(wp_insert_user(['user_login' => 'ann', 'user_pass' => 'secret', 'user_email' => 'ann@example.org', 'role' => 'author']));

        $this->settings(PasswordLogin::DisabledForRoles, ['editor']);
        self::assertTrue(Plugin::instance()->passwordLogin()->isDisabledFor($editor));
        self::assertFalse(Plugin::instance()->passwordLogin()->isDisabledFor($author));

        $this->configureProviders(['company' => self::providerConfig()]);
        $this->settings(PasswordLogin::Disabled);
        self::assertTrue(Plugin::instance()->passwordLogin()->isDisabledFor($author));
        $classes = apply_filters('login_body_class', []);
        self::assertIsArray($classes);
        self::assertContains('oidcauthentication-password-disabled', $classes);
    }

    private static function user(mixed $id): WP_User
    {
        self::assertIsInt($id);

        return new WP_User($id);
    }

    /**
     * @param list<string> $roles
     */
    private function settings(PasswordLogin $passwordLogin, array $roles = []): void
    {
        update_option(PluginSettings::OPTION, new PluginSettings($passwordLogin, $roles)->toArray(), false);
    }
}
