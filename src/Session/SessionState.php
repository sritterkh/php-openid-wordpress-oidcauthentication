<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Session;

use Sritterkh\OpenIdConnect\AuthenticationResult;
use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;

\defined('ABSPATH') || exit;

/**
 * How the user of a WordPress session authenticated at the provider. Kept in the session (the session tokens of
 * the user, stored server-side) for logout support.
 */
final class SessionState
{
    public const KEY = 'oidcauthentication';

    /**
     * @param list<string> $amr
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $issuer,
        public readonly string $subject,
        public readonly ?string $sessionId,
        public readonly ?string $acr,
        public readonly int $authTime,
        public readonly array $amr = [],
        public readonly ?string $idToken = null,
    ) {}

    public static function fromResult(Provider $provider, AuthenticationResult $result): self
    {
        $idToken = $result->idToken;

        return new self(
            $provider->identifier,
            $idToken->issuer(),
            $idToken->subject(),
            $idToken->sessionId(),
            $idToken->acr(),
            // Without auth_time, the token's issue time is the best (latest possible) approximation.
            ($idToken->authTime() ?? $idToken->issuedAt())->getTimestamp(),
            $idToken->amr(),
            // Kept for "id_token_hint" in RP-initiated logout.
            $idToken->raw,
        );
    }

    /**
     * @return array{provider: string, iss: string, sub: string, sid: string|null, acr: string|null, auth_time: int, amr: list<string>, id_token: string|null}
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'iss' => $this->issuer,
            'sub' => $this->subject,
            'sid' => $this->sessionId,
            'acr' => $this->acr,
            'auth_time' => $this->authTime,
            'amr' => $this->amr,
            'id_token' => $this->idToken,
        ];
    }

    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data) || !\is_string($data['provider'] ?? null) || !\is_string($data['iss'] ?? null) || !\is_string($data['sub'] ?? null) || !\is_int($data['auth_time'] ?? null)) {
            return null;
        }
        $amr = \is_array($data['amr'] ?? null) ? array_values(array_filter($data['amr'], is_string(...))) : [];

        return new self(
            $data['provider'],
            $data['iss'],
            $data['sub'],
            \is_string($data['sid'] ?? null) ? $data['sid'] : null,
            \is_string($data['acr'] ?? null) ? $data['acr'] : null,
            $data['auth_time'],
            $amr,
            \is_string($data['id_token'] ?? null) ? $data['id_token'] : null,
        );
    }
}
