<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;

\defined('ABSPATH') || exit;

/**
 * Sends a PSR-7 response and ends the request.
 */
final class ResponseEmitter
{
    private function __construct() {}

    /**
     * @param list<string> $removeHeaders headers sent by WordPress before that must not be sent, e.g. "X-Frame-Options"
     */
    public static function emit(ResponseInterface $response, array $removeHeaders = []): never
    {
        if (!headers_sent()) {
            foreach ($removeHeaders as $header) {
                header_remove($header);
            }
            status_header($response->getStatusCode());
            foreach ($response->getHeaders() as $name => $values) {
                foreach ($values as $index => $value) {
                    header($name . ': ' . $value, $index === 0 && strtolower((string) $name) !== 'set-cookie');
                }
            }
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the response body is prepared by the endpoints
        echo $response->getBody();

        exit;
    }
}
