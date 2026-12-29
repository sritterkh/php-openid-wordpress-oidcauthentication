<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use CurlHandle;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuth\Exception\ConfigurationException;

\defined('ABSPATH') || exit;

/**
 * PSR-18 client on top of the HTTP API of WordPress (wp_remote_request()), so proxy settings, the CA bundle and the
 * "http_request_args" and "pre_http_request" filters apply. Redirects are not followed and HTTP errors are
 * responses, as PSR-18 requires.
 *
 * For mutual TLS (RFC 8705), the client certificate is set on the cURL handle; WordPress uses cURL whenever the
 * extension is available.
 */
final class WordPressHttpClient implements ClientInterface
{
    /** Request argument naming the client certificate, for code that inspects the requests (e.g. tests). */
    public const CERTIFICATE_ARGUMENT = 'oidcauthentication_client_certificate';

    private readonly Psr17Factory $factory;

    /**
     * @param non-empty-string|null $certificate
     * @param non-empty-string|null $key
     */
    private function __construct(
        public readonly ?string $certificate = null,
        public readonly ?string $key = null,
        private readonly ?string $passphrase = null,
        private readonly int $timeout = 10,
    ) {
        $this->factory = new Psr17Factory();
    }

    public static function create(int $timeout = 10): self
    {
        return new self(timeout: $timeout);
    }

    /**
     * Configuration ("extensions" of a provider): {"mtls": {"certificate": "/path/client.crt", "key":
     * "/path/client.key", "passphrase": "env://CLIENT_KEY_PASSPHRASE"}}.
     *
     * @param array<array-key, mixed> $options
     *
     * @throws ConfigurationException
     */
    public static function withClientCertificate(array $options): self
    {
        $certificate = self::path($options['certificate'] ?? null);
        $key = self::path($options['key'] ?? null);
        if ($certificate === null || $key === null) {
            throw ConfigurationException::invalid('Mutual TLS needs "certificate" and "key" (file paths).');
        }
        $passphrase = $options['passphrase'] ?? null;

        return new self($certificate, $key, \is_string($passphrase) && $passphrase !== '' ? $passphrase : null);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }
        $body = (string) $request->getBody();
        $arguments = [
            'method' => $request->getMethod(),
            'headers' => $headers,
            'timeout' => (float) $this->timeout,
            'redirection' => 0,
            'httpversion' => '1.1',
            'user-agent' => $request->getHeaderLine('User-Agent') !== '' ? $request->getHeaderLine('User-Agent') : 'oidcauthentication (WordPress/' . get_bloginfo('version') . ')',
            // Providers in internal networks are common; the client library enforces its own URL policy.
            'reject_unsafe_urls' => false,
        ];

        if ($body !== '') {
            $arguments['body'] = $body;
        }

        $configureCurl = null;
        $certificate = $this->certificate;
        $key = $this->key;
        if ($certificate !== null && $key !== null) {
            $arguments[self::CERTIFICATE_ARGUMENT] = $certificate;
            $passphrase = $this->passphrase === null ? null : new WordPressKeyProvider()->secret(SecretReference::fromString(self::secretUri($this->passphrase)));
            // The HTTP API of WordPress has no options for client certificates (mutual TLS, RFC 8705); they are set on the
            // cURL handle of the request through the action "http_api_curl", which exists for this purpose.
            $configureCurl = static function (mixed $handle) use ($certificate, $key, $passphrase): void {
                if ($handle instanceof CurlHandle) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                    curl_setopt($handle, \CURLOPT_SSLCERT, $certificate);
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                    curl_setopt($handle, \CURLOPT_SSLKEY, $key);
                    if ($passphrase !== null && $passphrase !== '') {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                        curl_setopt($handle, \CURLOPT_KEYPASSWD, $passphrase);
                    }
                }
            };
            add_action('http_api_curl', $configureCurl);
        }

        try {
            $result = wp_remote_request((string) $request->getUri(), $arguments);
        } finally {
            if ($configureCurl !== null) {
                remove_action('http_api_curl', $configureCurl);
            }
        }

        if (is_wp_error($result)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the request object is not output
            throw new NetworkException($request, esc_html($result->get_error_message()));
        }

        $status = wp_remote_retrieve_response_code($result);
        $response = $this->factory->createResponse(\is_int($status) && $status > 0 ? $status : 500);
        foreach (self::headers($result) as $name => $values) {
            $response = $response->withHeader($name, $values);
        }

        return $response->withBody($this->factory->createStream(wp_remote_retrieve_body($result)));
    }

    /**
     * @param array<array-key, mixed> $result
     *
     * @return array<string, list<string>>
     */
    private static function headers(array $result): array
    {
        $headers = $result['headers'] ?? [];
        if (\is_object($headers) && method_exists($headers, 'getAll')) {
            $headers = $headers->getAll();
        }
        if (!\is_array($headers)) {
            return [];
        }

        $normalized = [];
        foreach ($headers as $name => $values) {
            $values = array_values(array_filter(\is_array($values) ? $values : [$values], is_scalar(...)));
            if (\is_string($name) && $name !== '' && $values !== []) {
                $normalized[$name] = array_map(strval(...), $values);
            }
        }

        return $normalized;
    }

    /**
     * @return non-empty-string|null
     */
    private static function path(mixed $value): ?string
    {
        $value = \is_string($value) ? trim($value) : '';
        $path = str_starts_with($value, 'file://') ? substr($value, 7) : $value;

        return $path !== '' ? $path : null;
    }

    /**
     * Encrypted values and references are used as they are; anything else is a plain passphrase.
     */
    private static function secretUri(string $value): string
    {
        return preg_match('/^(wp-encrypted|env|file):\/\//', $value) === 1 || str_starts_with($value, 'plain:') ? $value : 'plain:' . $value;
    }
}
