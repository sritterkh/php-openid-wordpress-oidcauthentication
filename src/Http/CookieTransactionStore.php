<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\IntegrationKit\Http\TransactionCookie;
use Sritterkh\OAuth\Grant\AuthorizationCode\AuthorizationTransaction;
use Sritterkh\OAuth\Grant\AuthorizationCode\TransactionStore;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;

\defined('ABSPATH') || exit;

/**
 * Keeps pending authorization transactions in an encrypted cookie bound to the browser ({@see TransactionCookie});
 * WordPress has no session before the login. Each transaction carries its target ({@see PendingLogin}).
 */
final class CookieTransactionStore implements TransactionStore
{
    public const COOKIE = 'oidcauthentication_tx';
    public const MAX_PENDING = 3;

    private function __construct(private readonly TransactionCookie $cookie) {}

    public static function fromRequest(ServerRequestInterface $request, SecretEncryption $encryption, int $now): self
    {
        $value = $request->getCookieParams()[self::COOKIE] ?? null;

        return new self(new TransactionCookie(self::COOKIE, $encryption->box(), self::MAX_PENDING)->load(\is_string($value) ? $value : null, $now));
    }

    public function save(AuthorizationTransaction $transaction): void
    {
        $this->savePending($transaction, new PendingLogin());
    }

    public function savePending(AuthorizationTransaction $transaction, PendingLogin $pending): void
    {
        $this->cookie->saveWithData($transaction, $pending->toArray());
    }

    public function take(string $state): ?AuthorizationTransaction
    {
        return $this->cookie->take($state);
    }

    /**
     * The target of a transaction taken during this request.
     */
    public function pendingOf(string $state): ?PendingLogin
    {
        $data = $this->cookie->dataOf($state);

        return $data !== null ? PendingLogin::fromArray($data) : null;
    }

    /**
     * Writes the cookie if transactions were added or taken.
     */
    public function applyTo(ResponseInterface $response, bool $secure): ResponseInterface
    {
        $header = $this->cookie->header($secure);

        return $header === null ? $response : $response->withAddedHeader('Set-Cookie', $header);
    }
}
