<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

\defined('ABSPATH') || exit;

/**
 * The product behind a provider. It selects the preset and the icon; the protocol itself is always standard OpenID
 * Connect.
 */
enum ProviderType: string
{
    case Generic = 'generic';
    case BareId = 'bare_id';
    case Keycloak = 'keycloak';
    case EntraId = 'entra_id';
    case Adfs = 'adfs';
    case Google = 'google';
    case Auth0 = 'auth0';

    public function label(): string
    {
        return match ($this) {
            self::Generic => 'OpenID Connect',
            self::BareId => 'Bare.ID',
            self::Keycloak => 'Keycloak',
            self::EntraId => 'Microsoft Entra ID',
            self::Adfs => 'Active Directory Federation Services',
            self::Google => 'Google',
            self::Auth0 => 'Auth0',
        };
    }

    /**
     * The icon below "assets/icons/".
     */
    public function icon(): string
    {
        return $this->value . '.svg';
    }
}
