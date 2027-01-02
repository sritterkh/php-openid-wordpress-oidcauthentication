<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Tests\Integration;

use DateInterval;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\NetworkExceptionInterface;
use RuntimeException;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\WordPressChevalierSso\Environment\Logger;
use Sritterkh\WordPressChevalierSso\Environment\NetworkException;
use Sritterkh\WordPressChevalierSso\Environment\SecretEncryption;
use Sritterkh\WordPressChevalierSso\Environment\TransientCache;
use Sritterkh\WordPressChevalierSso\Environment\WordPressHttpClient;
use Sritterkh\WordPressChevalierSso\Environment\WordPressKeyProvider;
use Sritterkh\WordPressChevalierSso\Http\CookieTransactionStore;
use Sritterkh\WordPressChevalierSso\Http\ServerRequestFactory;
use WP_Error;

#[CoversClass(WordPressHttpClient::class)]
#[CoversClass(NetworkException::class)]
#[CoversClass(TransientCache::class)]
#[CoversClass(SecretEncryption::class)]
#[CoversClass(WordPressKeyProvider::class)]
#[CoversClass(Logger::class)]
#[CoversClass(ServerRequestFactory::class)]
final class EnvironmentTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        remove_all_actions('chevalier_sso_log');
        parent::tearDown();
    }

    #[Test]
    public function requestsCarryOnlyTheSanitizedValuesOfTheEndpoints(): void
    {
        $saved = $_SERVER;
        $_SERVER['HTTP_HOST'] = 'attacker.example';
        $_SERVER['HTTP_X_SECRET'] = 'header';
        try {
            $request = self::serverRequest('POST', '/wp-login.php', ['action' => 'chevalier-sso-callback', 'provider' => 'Company<', 'other' => 'x'], [CookieTransactionStore::COOKIE => "abc%41\x01", 'wordpress_logged_in_x' => 'session'], ['code' => "c%2Fd\n", 'error_description' => '<b>No</b>', 'unrelated' => 'y']);
        } finally {
            $_SERVER = $saved;
        }

        self::assertSame(['action' => 'chevalier-sso-callback', 'provider' => 'company'], $request->getQueryParams());
        self::assertSame(['code' => 'c%2Fd', 'error_description' => 'No'], $request->getParsedBody());
        self::assertSame([CookieTransactionStore::COOKIE => 'abc%41'], $request->getCookieParams());
        self::assertSame('example.org', $request->getUri()->getHost(), 'the host comes from the home URL');
        self::assertSame('/wp-login.php', $request->getUri()->getPath());
        self::assertSame([], $request->getHeader('x-secret'));
        self::assertSame(['REQUEST_METHOD' => 'POST'], $request->getServerParams());
    }

    #[Test]
    #[Group('library-types')]
    public function theHttpClientUsesTheHttpApiOfWordPress(): void
    {
        $seen = [];
        add_filter('pre_http_request', static function (mixed $preempt, array $arguments, string $url) use (&$seen): array {
            $seen = ['url' => $url] + $arguments;

            return ['headers' => ['content-type' => 'application/json', 'dpop-nonce' => ['n1']], 'body' => '{"ok":true}', 'response' => ['code' => 400, 'message' => 'Bad Request'], 'cookies' => [], 'filename' => null];
        }, 10, 3);

        $response = WordPressHttpClient::create()->sendRequest(new Request('POST', 'https://op.test/token', ['Content-Type' => 'application/x-www-form-urlencoded'], 'a=b'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('{"ok":true}', (string) $response->getBody());
        self::assertSame('n1', $response->getHeaderLine('DPoP-Nonce'));
        self::assertSame('https://op.test/token', $seen['url']);
        self::assertSame('POST', $seen['method']);
        self::assertSame('a=b', $seen['body']);
        self::assertSame(0, $seen['redirection'], 'redirects are not followed');
        self::assertArrayNotHasKey(WordPressHttpClient::CERTIFICATE_ARGUMENT, $seen);
    }

    #[Test]
    #[Group('library-types')]
    public function clientCertificatesAreSentForMutualTls(): void
    {
        $seen = [];
        add_filter('pre_http_request', static function (mixed $preempt, array $arguments) use (&$seen): array {
            $seen = $arguments;

            return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        }, 10, 2);

        $client = WordPressHttpClient::withClientCertificate(['certificate' => 'file:///keys/client.crt', 'key' => '/keys/client.key', 'passphrase' => 'secret']);
        $client->sendRequest(new Request('GET', 'https://op.test/'));

        self::assertSame('/keys/client.crt', $client->certificate);
        self::assertSame('/keys/client.key', $client->key);
        self::assertSame('/keys/client.crt', $seen[WordPressHttpClient::CERTIFICATE_ARGUMENT]);
        self::assertFalse(has_action('http_api_curl'), 'the certificate is only set for the request');

        $this->expectExceptionMessage('certificate');
        WordPressHttpClient::withClientCertificate(['certificate' => '/keys/client.crt']);
    }

    #[Test]
    #[Group('library-types')]
    public function transportErrorsAreNetworkExceptions(): void
    {
        add_filter('pre_http_request', static fn(): WP_Error => new WP_Error('http_request_failed', 'Connection refused'));

        $this->expectException(NetworkExceptionInterface::class);
        $this->expectExceptionMessage('Connection refused');
        WordPressHttpClient::create()->sendRequest(new Request('GET', 'https://op.test/'));
    }

    #[Test]
    public function theCacheStoresValuesInTransients(): void
    {
        $cache = new TransientCache();

        self::assertTrue($cache->set('key', false, 60));
        self::assertTrue($cache->has('key'));
        self::assertFalse($cache->get('key', 'default'), 'false is a value');
        self::assertTrue($cache->setMultiple(['a' => 1, 'b' => 2], new DateInterval('PT1M')));
        self::assertSame(['a' => 1, 'b' => 2, 'c' => null], $cache->getMultiple(['a', 'b', 'c']));

        $cache->deleteMultiple(['a']);
        self::assertNull($cache->get('a'));
        $cache->set('b', 3, 0);
        self::assertFalse($cache->has('b'), 'a lifetime of 0 deletes');

        $cache->clear();
        self::assertSame('default', $cache->get('key', 'default'));
    }

    #[Test]
    #[Group('library-types')]
    public function encryptedSecretsAndKeysAreResolved(): void
    {
        $encryption = new SecretEncryption();
        $secret = $encryption->encrypt('a-secret');
        $keys = new WordPressKeyProvider($encryption);

        self::assertTrue(SecretEncryption::isEncrypted($secret));
        self::assertSame('a-secret', $keys->secret(SecretReference::fromString($secret)));
        self::assertSame('plain-secret', $keys->secret(SecretReference::fromString('plain:plain-secret')));

        $jwk = '{"kty":"oct","k":"' . rtrim(strtr(base64_encode(str_repeat('k', 32)), '+/', '-_'), '=') . '"}';
        self::assertCount(1, $keys->keys(KeyReference::fromString($encryption->encrypt($jwk))));

        $this->expectExceptionMessage('cannot be decrypted');
        new SecretEncryption(str_repeat('x', 64))->decrypt($secret);
    }

    #[Test]
    public function logEntriesArePassedToAnAction(): void
    {
        $entries = [];
        add_action('chevalier_sso_log', static function (string $level, string $message) use (&$entries): void {
            $entries[] = [$level, $message];
        }, 10, 2);

        new Logger()->info('Login with provider "{provider}" by {exception}.', ['provider' => 'company', 'exception' => new RuntimeException()]);

        self::assertSame([['info', 'Login with provider "company" by RuntimeException.']], $entries);
    }
}
