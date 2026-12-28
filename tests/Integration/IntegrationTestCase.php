<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use DateTimeImmutable;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OAuthTestKit\Clock\FrozenClock;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OAuthTestKit\TestEnvironment;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\WordPressOidcAuthentication\Http\ServerRequestFactory;
use Sritterkh\WordPressOidcAuthentication\Plugin;
use wpdb;

/**
 * Runs every test in a database transaction of the WordPress installed by the bootstrap, with a fake OpenID
 * Provider as HTTP client of the plugin.
 *
 * Against a release archive (OIDCAUTHENTICATION_PLUGIN_DIR), the plugin uses its scoped copies of the libraries: the
 * provider is reached through the HTTP API of WordPress, and requests are created by the plugin from the
 * superglobals, as in production.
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

        $this->provider = new FakeOpenIdProvider('https://op.test', self::isRelease() ? new FrozenClock(new DateTimeImmutable()) : null)
            ->addUser('alice', [
                'email' => 'alice@example.org',
                'email_verified' => true,
                'given_name' => 'Alice',
                'family_name' => 'Example',
                'name' => 'Alice Example',
                'preferred_username' => 'alice',
                'groups' => ['members'],
            ]);
        if (self::isRelease()) {
            add_filter('pre_http_request', $this->sendToProvider(...), 10, 3);
        } else {
            $environment = new TestEnvironment($this->provider, $this->provider->clock)->environment;
            add_filter('oidcauthentication_environment', static fn(): Environment => $environment);
        }
        add_action('set_logged_in_cookie', function (string $cookie, int $expire, int $expiration, int $userId): void {
            $this->loggedInCookies[] = [$cookie, $userId];
        }, 10, 4);
        Plugin::instance()->reset();
    }

    protected function tearDown(): void
    {
        self::database()->query('ROLLBACK');
        remove_all_filters('oidcauthentication_environment');
        remove_all_filters('pre_http_request');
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
        $response = Plugin::instance()->endpointController()->handle($endpoint, self::serverRequest($body === null ? 'GET' : 'POST', '/wp-login.php', $query, $cookies, $body));

        // A copy, as the response of a release archive implements the scoped interfaces.
        return new Response($response->getStatusCode(), $response->getHeaders(), (string) $response->getBody());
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

    protected static function isRelease(): bool
    {
        return \is_string(getenv('OIDCAUTHENTICATION_PLUGIN_DIR')) && getenv('OIDCAUTHENTICATION_PLUGIN_DIR') !== '';
    }

    /**
     * The request as the plugin creates it from the superglobals.
     *
     * @param array<string, string>      $query
     * @param array<string, string>      $cookies
     * @param array<string, string>|null $body
     *
     * @return ServerRequestInterface not declared natively: of a release archive, it implements the scoped interface
     */
    protected static function serverRequest(string $method, string $path, array $query = [], array $cookies = [], ?array $body = null): mixed
    {
        $saved = [$_GET, $_POST, $_COOKIE, $_SERVER];
        $_GET = wp_slash($query);
        $_POST = $body === null ? [] : wp_slash($body);
        $_COOKIE = wp_slash($cookies);
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $path . ($query === [] ? '' : '?' . http_build_query($query));
        try {
            return ServerRequestFactory::fromGlobals();
        } finally {
            [$_GET, $_POST, $_COOKIE, $_SERVER] = $saved;
        }
    }

    /**
     * Passes the requests of the plugin to the provider (filter pre_http_request).
     *
     * @param false|array<string, mixed> $response
     * @param array<string, mixed>       $arguments
     *
     * @return false|array<string, mixed>
     */
    private function sendToProvider(false|array $response, array $arguments, string $url): false|array
    {
        if (!str_starts_with($url, $this->provider->issuer . '/')) {
            return $response;
        }
        $headers = \is_array($arguments['headers'] ?? null) ? $arguments['headers'] : [];
        $body = \is_string($arguments['body'] ?? null) ? $arguments['body'] : null;
        $method = \is_string($arguments['method'] ?? null) ? $arguments['method'] : 'GET';
        $answer = $this->provider->sendRequest(new Request($method, $url, $headers, $body));

        return [
            'headers' => array_map(static fn(array $values): string => implode(', ', $values), $answer->getHeaders()),
            'body' => (string) $answer->getBody(),
            'response' => ['code' => $answer->getStatusCode(), 'message' => $answer->getReasonPhrase()],
            'cookies' => [],
            'filename' => null,
        ];
    }
}
