<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Exception\TransactionException;
use Sritterkh\OAuth\Grant\AuthorizationCode\AuthorizationTransaction;
use Sritterkh\OAuth\Grant\AuthorizationCode\TransactionStore;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;

/**
 * Keeps pending authorization transactions in an encrypted cookie bound to the browser; WordPress has no session
 * before the login.
 *
 * The cookie is HttpOnly, SameSite=Lax (sent on the top-level redirect back from the provider) and Secure on HTTPS.
 * Transactions are single-use, expire, and at most {@see MAX_PENDING} are kept to stay below cookie size limits.
 */
final class CookieTransactionStore implements TransactionStore
{
    public const COOKIE = 'oidcauthentication_tx';
    public const MAX_PENDING = 3;

    /** @var array<string, array{transaction: array<array-key, mixed>, pending: PendingLogin}> */
    private array $entries;

    private bool $changed = false;

    /** @var array<string, PendingLogin> transactions taken during this request */
    private array $taken = [];

    /**
     * @param array<string, array{transaction: array<array-key, mixed>, pending: PendingLogin}> $entries
     */
    private function __construct(
        private readonly SecretEncryption $encryption,
        array $entries,
    ) {
        $this->entries = $entries;
    }

    public static function fromRequest(ServerRequestInterface $request, SecretEncryption $encryption, int $now): self
    {
        $value = $request->getCookieParams()[self::COOKIE] ?? null;
        $entries = [];
        if (\is_string($value) && $value !== '') {
            try {
                $decoded = json_decode($encryption->decrypt(SecretEncryption::PREFIX . $value), true, 16, \JSON_THROW_ON_ERROR);
                $entries = \is_array($decoded) ? self::validEntries($decoded, $now) : [];
            } catch (OAuthException|JsonException) {
                $entries = []; // tampered, outdated or foreign cookie: start fresh
            }
        }

        return new self($encryption, $entries);
    }

    public function save(AuthorizationTransaction $transaction): void
    {
        $this->savePending($transaction, new PendingLogin());
    }

    public function savePending(AuthorizationTransaction $transaction, PendingLogin $pending): void
    {
        $this->entries[$transaction->state] = ['transaction' => $transaction->toArray(), 'pending' => $pending];
        $this->entries = \array_slice($this->entries, -self::MAX_PENDING, null, true);
        $this->changed = true;
    }

    public function take(string $state): ?AuthorizationTransaction
    {
        $entry = $this->entries[$state] ?? null;
        if ($entry === null) {
            return null;
        }

        unset($this->entries[$state]);
        $this->changed = true;
        $this->taken[$state] = $entry['pending'];

        try {
            return AuthorizationTransaction::fromArray($entry['transaction']);
        } catch (TransactionException) {
            return null;
        }
    }

    /**
     * The target of a transaction taken during this request.
     */
    public function pendingOf(string $state): ?PendingLogin
    {
        return $this->taken[$state] ?? null;
    }

    /**
     * Writes the cookie if transactions were added or taken.
     */
    public function applyTo(ResponseInterface $response, bool $secure): ResponseInterface
    {
        if (!$this->changed) {
            return $response;
        }

        $attributes = '; Path=/; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : '');
        if ($this->entries === []) {
            return $response->withAddedHeader('Set-Cookie', self::COOKIE . '=; Max-Age=0' . $attributes);
        }

        $data = array_map(static fn(array $entry): array => ['transaction' => $entry['transaction']] + $entry['pending']->toArray(), $this->entries);
        $value = substr($this->encryption->encrypt(json_encode($data, \JSON_THROW_ON_ERROR)), \strlen(SecretEncryption::PREFIX));

        return $response->withAddedHeader('Set-Cookie', self::COOKIE . '=' . $value . '; Max-Age=3600' . $attributes);
    }

    /**
     * @param array<array-key, mixed> $decoded
     *
     * @return array<string, array{transaction: array<array-key, mixed>, pending: PendingLogin}>
     */
    private static function validEntries(array $decoded, int $now): array
    {
        $entries = [];
        foreach ($decoded as $state => $entry) {
            $pending = \is_array($entry) ? PendingLogin::fromArray($entry) : null;
            if (
                \is_string($state)
                && $pending !== null
                && \is_array($entry['transaction'] ?? null)
                && \is_int($entry['transaction']['expires_at'] ?? null)
                && $entry['transaction']['expires_at'] > $now
            ) {
                $entries[$state] = ['transaction' => $entry['transaction'], 'pending' => $pending];
            }
        }

        return $entries;
    }
}
