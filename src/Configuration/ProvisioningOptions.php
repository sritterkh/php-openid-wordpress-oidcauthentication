<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\OAuth\Exception\ConfigurationException;

\defined('ABSPATH') || exit;

/**
 * Rules for creating, linking and updating WordPress users from OpenID Connect claims.
 *
 * Mapped fields are the profile fields in {@see PROFILE_FIELDS} and user meta ("meta.<key>"). Credentials, roles,
 * capabilities and session data can never be set from claims.
 */
final class ProvisioningOptions
{
    /** Profile fields that can be mapped, with the field of wp_insert_user(). */
    public const PROFILE_FIELDS = [
        'email' => 'user_email',
        'first_name' => 'first_name',
        'last_name' => 'last_name',
        'display_name' => 'display_name',
        'nickname' => 'nickname',
        'url' => 'user_url',
        'description' => 'description',
        'locale' => 'locale',
    ];

    public const META_PREFIX = 'meta.';

    public const DEFAULT_CLAIM_MAPPING = ['email' => 'email', 'first_name' => 'given_name', 'last_name' => 'family_name', 'display_name' => 'name'];

    /**
     * @param array<string, string> $claimMapping field ({@see PROFILE_FIELDS} or "meta.<key>") => claim name
     * @param string|null           $defaultRole  role of new users; null: the site's default role
     * @param list<RoleMappingRule> $roleMapping
     */
    public function __construct(
        public readonly ProvisioningMode $mode = ProvisioningMode::CreateAndLink,
        public readonly bool $linkByVerifiedEmail = false,
        public readonly ?string $defaultRole = null,
        public readonly array $claimMapping = self::DEFAULT_CLAIM_MAPPING,
        public readonly array $roleMapping = [],
        public readonly bool $synchronizeRoles = false,
        public readonly string $usernameClaim = 'preferred_username',
        public readonly AccessRules $access = new AccessRules(),
    ) {
        foreach (array_keys($claimMapping) as $field) {
            if (!self::isMappableField($field)) {
                throw ConfigurationException::invalid(\sprintf('The user field "%s" cannot be set from claims; use one of %s or "meta.<key>".', esc_html($field), esc_html(implode(', ', array_keys(self::PROFILE_FIELDS)))));
            }
        }
        foreach ([$defaultRole, ...array_map(static fn(RoleMappingRule $rule): string => $rule->role, $roleMapping)] as $role) {
            if ($role !== null && preg_match('/^[a-z0-9_-]+$/', $role) !== 1) {
                throw ConfigurationException::invalid(\sprintf('"%s" is not a valid role name.', esc_html($role)));
            }
        }
    }

    /**
     * Profile fields and user meta keys that are not reserved by WordPress ("_…", "wp_…", capabilities, user level,
     * session tokens).
     */
    public static function isMappableField(string $field): bool
    {
        if (isset(self::PROFILE_FIELDS[$field])) {
            return true;
        }
        if (!str_starts_with($field, self::META_PREFIX)) {
            return false;
        }
        $key = substr($field, \strlen(self::META_PREFIX));

        return preg_match('/^[a-z][a-z0-9_-]{0,100}$/i', $key) === 1
            && !str_starts_with(strtolower($key), 'wp_')
            && preg_match('/capabilities|user_level|session_tokens|oidcauthentication/i', $key) !== 1;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws ConfigurationException
     */
    public static function fromArray(array $config): self
    {
        $mode = ProvisioningMode::tryFrom(\is_string($config['mode'] ?? null) ? $config['mode'] : ProvisioningMode::CreateAndLink->value)
            ?? throw ConfigurationException::invalid('"provisioning.mode" must be one of: link, create, create_and_link.');

        $claimMapping = $config['claim_mapping'] ?? null;
        if ($claimMapping !== null && (!\is_array($claimMapping) || array_filter($claimMapping, is_string(...)) !== $claimMapping)) {
            throw ConfigurationException::invalid('"provisioning.claim_mapping" must map user fields to claim names.');
        }

        $rules = [];
        foreach (\is_array($config['role_mapping'] ?? null) ? $config['role_mapping'] : [] as $rule) {
            if (!\is_array($rule) || !\is_string($rule['claim'] ?? null) || !\is_string($rule['value'] ?? null) || !\is_string($rule['role'] ?? null)) {
                throw ConfigurationException::invalid('Every "provisioning.role_mapping" rule needs "claim", "value" and "role".');
            }
            $rules[] = new RoleMappingRule($rule['claim'], $rule['value'], $rule['role']);
        }

        $defaultRole = $config['default_role'] ?? null;
        if ($defaultRole !== null && (!\is_string($defaultRole))) {
            throw ConfigurationException::invalid('"provisioning.default_role" must be a role name.');
        }

        $roleSync = $config['role_sync'] ?? 'add';
        if (!\in_array($roleSync, ['add', 'sync'], true)) {
            throw ConfigurationException::invalid('"provisioning.role_sync" must be "add" or "sync".');
        }

        /** @var array<string, string>|null $claimMapping */
        return new self(
            $mode,
            ($config['link_by_verified_email'] ?? false) === true,
            $defaultRole === '' ? null : $defaultRole,
            $claimMapping ?? self::DEFAULT_CLAIM_MAPPING,
            $rules,
            $roleSync === 'sync',
            \is_string($config['username_claim'] ?? null) && $config['username_claim'] !== '' ? $config['username_claim'] : 'preferred_username',
            AccessRules::fromArray($config['access'] ?? null, 'provisioning.access'),
        );
    }

    /**
     * The claims referenced by access conditions, field and role mapping and the username.
     *
     * @return list<string>
     */
    public function claimReferences(): array
    {
        return [...$this->access->references(), ...array_values($this->claimMapping), ...array_map(static fn(RoleMappingRule $rule): string => $rule->claim, $this->roleMapping), $this->usernameClaim];
    }

    /**
     * @return array{mode: string, link_by_verified_email: bool, default_role: string|null, claim_mapping: array<string, string>, role_mapping: list<array{claim: string, value: string, role: string}>, role_sync: string, username_claim: string, access: array{match: string, rules: list<array{claim: string, value: string}>}}
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode->value,
            'link_by_verified_email' => $this->linkByVerifiedEmail,
            'default_role' => $this->defaultRole,
            'claim_mapping' => $this->claimMapping,
            'role_mapping' => array_map(static fn(RoleMappingRule $rule): array => ['claim' => $rule->claim, 'value' => $rule->value, 'role' => $rule->role], $this->roleMapping),
            'role_sync' => $this->synchronizeRoles ? 'sync' : 'add',
            'username_claim' => $this->usernameClaim,
            'access' => [
                'match' => $this->access->match,
                'rules' => array_map(static fn($condition): array => ['claim' => $condition->claim, 'value' => $condition->value], $this->access->conditions),
            ],
        ];
    }
}
