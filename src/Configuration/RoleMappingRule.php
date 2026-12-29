<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessCondition;
use Sritterkh\IntegrationKit\Claims\ClaimSet;

\defined('ABSPATH') || exit;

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
     * The claim is a reference of {@see ClaimSet}, e.g. "groups" or "access_token:roles".
     *
     * @param ClaimSet|array<string, mixed> $claims
     */
    public function matches(ClaimSet|array $claims): bool
    {
        return new AccessCondition($this->claim, $this->value)->matches($claims);
    }
}
