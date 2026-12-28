<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

/**
 * Grants a role when a claim (a string or a list of strings, e.g. "groups") contains a value.
 */
final class RoleMappingRule
{
    public function __construct(
        public readonly string $claim,
        public readonly string $value,
        public readonly string $role,
    ) {}

    /**
     * @param array<string, mixed> $claims
     */
    public function matches(array $claims): bool
    {
        $claim = $claims[$this->claim] ?? null;
        if (\is_string($claim)) {
            return $claim === $this->value;
        }

        return \is_array($claim) && \in_array($this->value, $claim, true);
    }
}
