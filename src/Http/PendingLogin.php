<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

\defined('ABSPATH') || exit;

/**
 * What WordPress remembers about a transaction besides the protocol data: where to go afterwards.
 */
final class PendingLogin
{
    /**
     * @param string $redirectTo the requested target ("redirect_to"), validated; empty for the default target
     */
    public function __construct(public readonly string $redirectTo = '') {}

    /**
     * @return array{redirect_to: string}
     */
    public function toArray(): array
    {
        return ['redirect_to' => $this->redirectTo];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        return \is_string($data['redirect_to'] ?? null) ? new self($data['redirect_to']) : null;
    }
}
