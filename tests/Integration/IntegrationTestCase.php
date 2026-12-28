<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OAuthTestKit\TestEnvironment;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\WordPressOidcAuthentication\Plugin;
use wpdb;

/**
 * Runs every test in a database transaction of the WordPress installed by the bootstrap, with a fake OpenID
 * Provider as HTTP client of the plugin.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected const CLIENT_SECRET = 'a-client-secret-with-at-least-32-bytes!';

    protected FakeOpenIdProvider $provider;

    /** @var list<array{string, int}> logged-in cookies set during the test, with the user ID */
    protected array $loggedInCookies = [];

    protected function setUp(): void
    {
        self::database()->query('START TRANSACTION');
        wp_cache_flush();

        $this->provider = new FakeOpenIdProvider('https://op.test')
            ->addUser('alice', [
                'email' => 'alice@example.org',
                'email_verified' => true,
                'given_name' => 'Alice',
                'family_name' => 'Example',
                'name' => 'Alice Example',
                'preferred_username' => 'alice',
                'groups' => ['members'],
            ]);
        $environment = new TestEnvironment($this->provider, $this->provider->clock)->environment;
        add_filter('oidcauthentication_environment', static fn(): Environment => $environment);
        add_action('set_logged_in_cookie', function (string $cookie, int $expire, int $expiration, int $userId): void {
            $this->loggedInCookies[] = [$cookie, $userId];
        }, 10, 4);
        Plugin::instance()->reset();
    }

    protected function tearDown(): void
    {
        self::database()->query('ROLLBACK');
        remove_all_filters('oidcauthentication_environment');
        remove_all_filters('oidcauthentication_authenticate');
        remove_all_actions('set_logged_in_cookie');
        wp_set_current_user(0);
        $_COOKIE = [];
        $_GET = [];
        $_REQUEST = [];
        wp_cache_flush();
        Plugin::instance()->reset();
    }

    /**
     * Every provider uses the client "wordpress" of the fake provider.
     *
     * @param array<string, array<array-key, mixed>> $providers identifier => configuration
     */
    protected function configureProviders(array $providers): void
    {
        update_option(ProviderRepository::OPTION, $providers, false);
        $this->provider->registerClient('wordpress', self::CLIENT_SECRET, array_map(self::redirectUri(...), array_keys($providers)));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<array-key, mixed>
     */
    protected static function providerConfig(array $overrides = []): array
    {
        return array_replace_recursive([
            'title' => 'Company',
            'issuer' => 'https://op.test',
            'client' => ['id' => 'wordpress', 'authentication' => ['method' => 'client_secret_basic', 'secret' => 'plain:' . self::CLIENT_SECRET]],
            'scopes' => ['profile', 'email'],
        ], $overrides);
    }

    protected static function redirectUri(string $provider): string
    {
        return 'https://example.org/wp-login.php?action=oidcauthentication-callback&provider=' . $provider;
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $cookies
     * @param array<string, string>|null $body
     */
    protected function endpoint(string $endpoint, array $query, array $cookies = [], ?array $body = null): ResponseInterface
    {
        $request = new ServerRequest($body === null ? 'GET' : 'POST', 'https://example.org/wp-login.php?' . http_build_query($query))
            ->withQueryParams($query)
            ->withCookieParams($cookies)
            ->withParsedBody($body);

        return Plugin::instance()->endpointController()->handle($endpoint, $request);
    }

    /**
     * Runs a complete login and returns the response of the callback.
     */
    protected function login(string $provider, ?string $redirectTo = null, string $subject = 'alice'): ResponseInterface
    {
        $start = $this->endpoint('login', ['provider' => $provider] + ($redirectTo !== null ? ['redirect_to' => $redirectTo] : []));
        self::assertSame(303, $start->getStatusCode());

        $callback = $this->provider->authorize($start->getHeaderLine('Location'), $subject);

        return $this->returnFromProvider($callback, self::transactionCookie($start));
    }

    /**
     * @param array<string, string> $cookies
     */
    protected function returnFromProvider(string $callbackUrl, array $cookies): ResponseInterface
    {
        parse_str((string) parse_url($callbackUrl, \PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        return $this->endpoint('callback', $query, $cookies);
    }

    /**
     * @return array<string, string>
     */
    protected static function transactionCookie(ResponseInterface $response): array
    {
        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            if (preg_match('/^' . CookieTransactionStore::COOKIE . '=([^;]+)/', $cookie, $match) === 1) {
                return [CookieTransactionStore::COOKIE => $match[1]];
            }
        }

        return [];
    }

    protected static function database(): wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }

    protected static function request(): ServerRequestInterface
    {
        return new ServerRequest('GET', 'https://example.org/');
    }
}
