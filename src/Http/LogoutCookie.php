<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;

/**
 * Remembers an RP-initiated logout (state and target) in an encrypted cookie until the user returns from the
 * provider; the WordPress session has already ended at that point.
 */
final class LogoutCookie
{
    public const COOKIE = 'oidcauthentication_logout';
    public const LIFETIME = 600;

    private function __construct() {}

    public static function set(ResponseInterface $response, string $state, string $returnUrl, int $now, bool $secure): ResponseInterface
    {
        $value = SecretEncryption::forTransactions()->encrypt(json_encode(['state' => $state, 'return_url' => $returnUrl, 'expires' => $now + self::LIFETIME], \JSON_THROW_ON_ERROR));

        return $response->withAddedHeader('Set-Cookie', self::COOKIE . '=' . substr($value, \strlen(SecretEncryption::PREFIX)) . '; Max-Age=' . self::LIFETIME . self::attributes($secure));
    }

    /**
     * @return array{state: string, return_url: string}|null
     */
    public static function read(ServerRequestInterface $request, int $now): ?array
    {
        $value = $request->getCookieParams()[self::COOKIE] ?? null;
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            $data = json_decode(SecretEncryption::forTransactions()->decrypt(SecretEncryption::PREFIX . $value), true, 4, \JSON_THROW_ON_ERROR);
        } catch (OAuthException|JsonException) {
            return null;
        }
        if (!\is_array($data) || !\is_string($data['state'] ?? null) || !\is_string($data['return_url'] ?? null) || !\is_int($data['expires'] ?? null) || $data['expires'] <= $now) {
            return null;
        }

        return ['state' => $data['state'], 'return_url' => $data['return_url']];
    }

    public static function clear(ResponseInterface $response, bool $secure): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', self::COOKIE . '=; Max-Age=0' . self::attributes($secure));
    }

    private static function attributes(bool $secure): string
    {
        return '; Path=/; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : '');
    }
}
