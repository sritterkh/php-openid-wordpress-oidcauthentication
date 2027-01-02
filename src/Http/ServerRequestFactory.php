<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Http;

use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

\defined('ABSPATH') || exit;

/**
 * Creates the PSR-7 request for the endpoints of the plugin from the current WordPress request.
 *
 * Only what the endpoints read is taken over, and sanitized: the parameters of the plugin and of the protocol
 * responses (authorization response, third-party initiated login, logout), the cookies of the plugin and the
 * content type. The URI is built from the home URL, not from the Host header. WordPress adds slashes to the
 * superglobals; they are removed here.
 */
final class ServerRequestFactory
{
    /**
     * Parameters of the plugin and of the protocol messages it receives (RFC 6749, RFC 9207, RFC 9396, OpenID
     * Connect Core 1.0 section 4, Session Management, Front- and Back-Channel Logout, JARM).
     */
    public const PARAMETERS = [
        // The plugin (wp-login.php actions and logout).
        'action', 'provider', 'redirect_to', 'register', 'id', '_wpnonce',
        // Authorization response.
        'code', 'state', 'iss', 'scope', 'authorization_details', 'session_state', 'response',
        'error', 'error_description', 'error_uri',
        // Third-party initiated login.
        'login_hint', 'target_link_uri',
        // Logout.
        'sid', 'logout_token',
    ];

    public const COOKIES = [CookieTransactionStore::COOKIE, LogoutCookie::COOKIE];

    private function __construct() {}

    public static function fromGlobals(): ServerRequestInterface
    {
        $method = isset($_SERVER['REQUEST_METHOD']) && \is_string($_SERVER['REQUEST_METHOD']) && strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) === 'POST' ? 'POST' : 'GET';
        $path = isset($_SERVER['REQUEST_URI']) && \is_string($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $home = wp_parse_url(home_url());
        $uri = (is_ssl() ? 'https' : 'http') . '://' . ($home['host'] ?? 'localhost') . (isset($home['port']) ? ':' . $home['port'] : '')
            . (str_starts_with($path, '/') ? $path : '/');

        $headers = [];
        if (isset($_SERVER['CONTENT_TYPE']) && \is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = sanitize_text_field(wp_unslash($_SERVER['CONTENT_TYPE']));
        }

        // The responses of the provider (callback, logout) carry no nonce: "state" binds them to the browser and is
        // verified by the library, as are the other protocol values.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $query = self::parameters($_GET);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $body = $method === 'POST' ? self::parameters($_POST) : null;
        $cookies = [];
        foreach (self::COOKIES as $name) {
            if (isset($_COOKIE[$name]) && \is_string($_COOKIE[$name])) {
                $cookies[$name] = self::protocolValue(wp_unslash($_COOKIE[$name]));
            }
        }

        return new ServerRequest($method, $uri, $headers, null, '1.1', ['REQUEST_METHOD' => $method])
            ->withQueryParams($query)->withParsedBody($body)->withCookieParams($cookies);
    }

    /**
     * @param array<array-key, mixed> $values the raw superglobal
     *
     * @return array<string, string>
     */
    private static function parameters(array $values): array
    {
        $parameters = [];
        foreach (self::PARAMETERS as $name) {
            if (!isset($values[$name]) || !\is_string($values[$name])) {
                continue;
            }
            $value = wp_unslash($values[$name]);
            $parameters[$name] = match ($name) {
                'provider' => sanitize_key($value),
                'error_description' => sanitize_text_field($value),
                default => self::protocolValue($value),
            };
        }

        return $parameters;
    }

    /**
     * Protocol values (codes, state, tokens, URIs) consist of visible ASCII characters (RFC 6749, appendix A:
     * VSCHAR); everything else is removed. Unlike sanitize_text_field(), this keeps "%xx" sequences, which opaque
     * values may contain.
     */
    private static function protocolValue(string $value): string
    {
        return (string) preg_replace('/[^\x20-\x7E]/', '', $value);
    }
}
