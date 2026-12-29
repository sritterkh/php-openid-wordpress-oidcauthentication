<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

\defined('ABSPATH') || exit;

/**
 * The general settings (option "oidcauthentication_settings").
 */
final class PluginSettings
{
    public const OPTION = 'oidcauthentication_settings';

    /**
     * @param list<string> $passwordLoginRoles roles that cannot sign in with a password ({@see PasswordLogin::DisabledForRoles})
     */
    public function __construct(
        public readonly PasswordLogin $passwordLogin = PasswordLogin::Allowed,
        public readonly array $passwordLoginRoles = [],
    ) {}

    public static function fromArray(mixed $data): self
    {
        if (!\is_array($data)) {
            return new self();
        }
        $roles = \is_array($data['password_login_roles'] ?? null) ? array_values(array_filter($data['password_login_roles'], static fn(mixed $role): bool => \is_string($role) && preg_match('/^[a-z0-9_-]+$/', $role) === 1)) : [];

        return new self(
            PasswordLogin::tryFrom(\is_string($data['password_login'] ?? null) ? $data['password_login'] : '') ?? PasswordLogin::Allowed,
            $roles,
        );
    }

    public static function fromWordPress(): self
    {
        return self::fromArray(get_option(self::OPTION, []));
    }

    /**
     * @return array{password_login: string, password_login_roles: list<string>}
     */
    public function toArray(): array
    {
        return ['password_login' => $this->passwordLogin->value, 'password_login_roles' => $this->passwordLoginRoles];
    }
}
