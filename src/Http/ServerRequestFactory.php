<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

\defined('ABSPATH') || exit;

/**
 * Creates the PSR-7 request of the current WordPress request. WordPress adds slashes to the superglobals; they
 * are removed here.
 */
final class ServerRequestFactory
{
    private function __construct() {}

    public static function fromGlobals(): ServerRequestInterface
    {
        $server = $_SERVER;
        $method = \is_string($server['REQUEST_METHOD'] ?? null) ? strtoupper($server['REQUEST_METHOD']) : 'GET';
        $host = \is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : (string) wp_parse_url(home_url(), \PHP_URL_HOST);
        $path = \is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '/';
        $uri = (is_ssl() ? 'https' : 'http') . '://' . $host . $path;

        $headers = [];
        foreach ($server as $name => $value) {
            if (\is_string($name) && \is_string($value) && str_starts_with($name, 'HTTP_')) {
                $headers[str_replace('_', '-', strtolower(substr($name, 5)))] = $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $name => $header) {
            if (\is_string($server[$name] ?? null) && $server[$name] !== '') {
                $headers[$header] = $server[$name];
            }
        }

        $request = new ServerRequest($method, $uri, $headers, null, '1.1', $server);

        // The responses of the provider (callback, logout) carry no nonce: "state" binds them to the browser and is
        // verified by the library; the values are validated there, not displayed.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $query = self::strings(wp_unslash($_GET));
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $body = $method === 'POST' ? self::strings(wp_unslash($_POST)) : null;

        return $request->withQueryParams($query)->withParsedBody($body)->withCookieParams(self::strings(wp_unslash($_COOKIE)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function strings(mixed $values): array
    {
        return \is_array($values) ? $values : [];
    }
}
