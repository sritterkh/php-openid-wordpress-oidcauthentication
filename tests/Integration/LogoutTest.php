<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sritterkh\WordPressOidcAuthentication\Http\EndpointController;
use Sritterkh\WordPressOidcAuthentication\Http\LogoutCookie;
use Sritterkh\WordPressOidcAuthentication\Login\ProviderLogout;
use Sritterkh\WordPressOidcAuthentication\Plugin;
use Sritterkh\WordPressOidcAuthentication\Session\RevocationList;
use Sritterkh\WordPressOidcAuthentication\Session\SessionGuard;
use WP_Session_Tokens;

#[CoversClass(EndpointController::class)]
#[CoversClass(ProviderLogout::class)]
#[CoversClass(LogoutCookie::class)]
#[CoversClass(RevocationList::class)]
#[CoversClass(SessionGuard::class)]
final class LogoutTest extends IntegrationTestCase
{
    #[Test]
    public function backChannelLogoutEndsTheSessionsOfTheProviderSession(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $userId = get_current_user_id();

        $response = $this->endpoint('backchannel-logout', ['provider' => 'company'], [], ['logout_token' => $this->provider->logoutToken('wordpress', 'alice', 'sid-alice')]);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($this->userOfNextRequest(), 'the revoked session is not accepted');
        self::assertSame([], WP_Session_Tokens::get_instance($userId)->get_all(), 'and destroyed');
    }

    #[Test]
    public function backChannelLogoutOfTheSubjectEndsOlderSessionsOnly(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $userId = get_current_user_id();

        $this->endpoint('backchannel-logout', ['provider' => 'company'], [], ['logout_token' => $this->provider->logoutToken('wordpress', 'alice')]);
        self::assertFalse($this->userOfNextRequest());

        // A later login is not affected.
        sleep(1); // session times have a resolution of seconds
        $this->login('company');
        self::assertSame($userId, $this->userOfNextRequest());
    }

    #[Test]
    public function sessionsOfOtherProviderSessionsStay(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $userId = get_current_user_id();

        $this->endpoint('backchannel-logout', ['provider' => 'company'], [], ['logout_token' => $this->provider->logoutToken('wordpress', 'alice', 'sid-other')]);

        self::assertSame($userId, $this->userOfNextRequest());
    }

    #[Test]
    public function invalidLogoutTokensAreRejected(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');

        $response = $this->endpoint('backchannel-logout', ['provider' => 'company'], [], ['logout_token' => $this->provider->logoutToken('another-client', 'alice', 'sid-alice')]);

        self::assertSame(400, $response->getStatusCode());
        self::assertGreaterThan(0, $this->userOfNextRequest());
    }

    #[Test]
    public function frontChannelLogoutEndsTheSessionsOfTheProviderSession(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');

        $response = $this->endpoint('frontchannel-logout', ['provider' => 'company', 'iss' => 'https://op.test', 'sid' => 'sid-alice']);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($this->userOfNextRequest());
        self::assertSame(400, $this->endpoint('frontchannel-logout', ['provider' => 'company', 'iss' => 'https://other.test', 'sid' => 'x'])->getStatusCode());
    }

    #[Test]
    public function loggingOutEndsTheSessionAtTheProvider(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->provider->allowPostLogoutRedirect('wordpress', 'https://example.org/wp-login.php?action=oidcauthentication-logged-out&provider=company');
        $this->login('company');
        $_COOKIE[self::loggedInCookieName()] = $this->loggedInCookies[0][0];

        $response = Plugin::instance()->providerLogout()->start(new ServerRequest('GET', 'https://example.org/wp-login.php?action=logout')->withQueryParams(['_wpnonce' => wp_create_nonce('log-out'), 'redirect_to' => '/goodbye/']));

        self::assertNotNull($response);
        self::assertSame(0, get_current_user_id());
        self::assertStringStartsWith('https://op.test/logout?', $response->getHeaderLine('Location'));
        $return = $this->provider->endSession($response->getHeaderLine('Location'));
        self::assertNotNull($return);
        self::assertNotEmpty($this->provider->endSessionRequests[0]['id_token_hint'] ?? null);

        parse_str((string) parse_url($return, \PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        preg_match('/^' . LogoutCookie::COOKIE . '=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie);
        $back = $this->endpoint('logged-out', $query, [LogoutCookie::COOKIE => $cookie[1] ?? '']);

        self::assertSame('/goodbye/', $back->getHeaderLine('Location'));
    }

    #[Test]
    public function logoutsWithoutValidNonceOrProviderSessionAreLeftToWordPress(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['logout_at_provider' => false])]);
        $this->login('company');
        $_COOKIE[self::loggedInCookieName()] = $this->loggedInCookies[0][0];
        $logout = Plugin::instance()->providerLogout();

        self::assertNull($logout->start(new ServerRequest('GET', '/')->withQueryParams(['_wpnonce' => 'invalid'])));
        self::assertNull($logout->start(new ServerRequest('GET', '/')->withQueryParams(['_wpnonce' => wp_create_nonce('log-out')])));
        self::assertGreaterThan(0, get_current_user_id());
    }

    #[Test]
    public function returnsWithUnknownStateGoToTheLoginPage(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);

        $response = $this->endpoint('logged-out', ['provider' => 'company', 'state' => 'unknown']);

        self::assertSame('https://example.org/wp-login.php?loggedout=true', $response->getHeaderLine('Location'));
    }

    /**
     * The user WordPress determines for a request with the logged-in cookie of the last login.
     */
    private function userOfNextRequest(): int|false
    {
        $cookie = end($this->loggedInCookies);
        self::assertIsArray($cookie);
        wp_set_current_user(0);
        $_COOKIE = [self::loggedInCookieName() => $cookie[0]];
        $user = apply_filters('determine_current_user', false);

        return \is_int($user) ? $user : false;
    }

    private static function loggedInCookieName(): string
    {
        $name = \constant('LOGGED_IN_COOKIE');
        self::assertIsString($name);

        return $name;
    }
}
