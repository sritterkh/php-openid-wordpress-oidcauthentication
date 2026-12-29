<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\IntegrationKit\Http\StateCookie;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;

\defined('ABSPATH') || exit;

/**
 * Remembers an RP-initiated logout (state and return URL) in an encrypted cookie until the user returns from the
 * provider; the WordPress session has already ended at that point.
 */
final class LogoutCookie
{
    public const COOKIE = 'oidcauthentication_logout';
    public const LIFETIME = 600;

    private function __construct() {}

    public static function set(ResponseInterface $response, string $state, string $returnUrl, int $now, bool $secure): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', self::cookie()->header(['state' => $state, 'return_url' => $returnUrl], $now, $secure));
    }

    /**
     * @return array{state: string, return_url: string}|null
     */
    public static function read(ServerRequestInterface $request, int $now): ?array
    {
        $value = $request->getCookieParams()[self::COOKIE] ?? null;
        $data = self::cookie()->read(\is_string($value) ? $value : null, $now);

        return isset($data['state'], $data['return_url']) ? ['state' => $data['state'], 'return_url' => $data['return_url']] : null;
    }

    public static function clear(ResponseInterface $response, bool $secure): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', self::cookie()->clearHeader($secure));
    }

    private static function cookie(): StateCookie
    {
        return new StateCookie(self::COOKIE, SecretEncryption::forTransactions()->box(), self::LIFETIME);
    }
}
