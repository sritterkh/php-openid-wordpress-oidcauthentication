<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Tests\Integration;

use DateInterval;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Client\NetworkExceptionInterface;
use RuntimeException;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\WordPressOidcAuthentication\Environment\Logger;
use Sritterkh\WordPressOidcAuthentication\Environment\NetworkException;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;
use Sritterkh\WordPressOidcAuthentication\Environment\TransientCache;
use Sritterkh\WordPressOidcAuthentication\Environment\WordPressHttpClient;
use Sritterkh\WordPressOidcAuthentication\Environment\WordPressKeyProvider;
use WP_Error;

#[CoversClass(WordPressHttpClient::class)]
#[CoversClass(NetworkException::class)]
#[CoversClass(TransientCache::class)]
#[CoversClass(SecretEncryption::class)]
#[CoversClass(WordPressKeyProvider::class)]
#[CoversClass(Logger::class)]
final class EnvironmentTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        remove_all_actions('oidcauthentication_log');
        parent::tearDown();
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
        add_action('oidcauthentication_log', static function (string $level, string $message) use (&$entries): void {
            $entries[] = [$level, $message];
        }, 10, 2);

        new Logger()->info('Login with provider "{provider}" by {exception}.', ['provider' => 'company', 'exception' => new RuntimeException()]);

        self::assertSame([['info', 'Login with provider "company" by RuntimeException.']], $entries);
    }
}
