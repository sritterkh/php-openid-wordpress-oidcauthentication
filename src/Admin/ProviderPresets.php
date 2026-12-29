<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Admin;

use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderType;

\defined('ABSPATH') || exit;

/**
 * The starting points for a new provider, the most common products first. Every preset uses secure defaults; the best
 * protocol options are negotiated from the provider's metadata.
 */
final class ProviderPresets
{
    /**
     * @return list<array{type: ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}>
     */
    public static function all(): array
    {
        return [
            ['type' => ProviderType::Keycloak, 'identifier' => 'keycloak', 'button_label' => __('Sign in', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => 'https://<host>/realms/<realm>', 'documentation' => 'https://www.keycloak.org/docs/latest/server_admin/#_oidc_clients'],
            ['type' => ProviderType::EntraId, 'identifier' => 'entra', 'button_label' => __('Sign in with Microsoft', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => 'https://login.microsoftonline.com/<tenant-id>/v2.0', 'documentation' => 'https://learn.microsoft.com/entra/identity-platform/v2-protocols-oidc'],
            ['type' => ProviderType::Google, 'identifier' => 'google', 'button_label' => __('Sign in with Google', 'oidcauthentication'), 'issuer' => 'https://accounts.google.com', 'issuer_hint' => 'https://accounts.google.com', 'documentation' => 'https://developers.google.com/identity/openid-connect/openid-connect'],
            ['type' => ProviderType::Adfs, 'identifier' => 'adfs', 'button_label' => __('Sign in with your company account', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => 'https://<adfs-host>/adfs', 'documentation' => 'https://learn.microsoft.com/windows-server/identity/ad-fs/development/ad-fs-openid-connect-oauth-concepts'],
            ['type' => ProviderType::Auth0, 'identifier' => 'auth0', 'button_label' => __('Sign in', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => 'https://<tenant>.<region>.auth0.com/', 'documentation' => 'https://auth0.com/docs/authenticate/protocols/openid-connect-protocol'],
            ['type' => ProviderType::Generic, 'identifier' => '', 'button_label' => __('Sign in', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => 'https://id.example.com', 'documentation' => 'https://openid.net/specs/openid-connect-discovery-1_0.html'],
            ['type' => ProviderType::BareId, 'identifier' => 'bareid', 'button_label' => __('Sign in with Bare.ID', 'oidcauthentication'), 'issuer' => '', 'issuer_hint' => __('shown in the Bare.ID administration', 'oidcauthentication'), 'documentation' => 'https://www.bare.id'],
        ];
    }

    /**
     * @return array{type: ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}|null
     */
    public static function get(string $type): ?array
    {
        foreach (self::all() as $preset) {
            if ($preset['type']->value === $type) {
                return $preset;
            }
        }

        return null;
    }

    public static function description(ProviderType $type): string
    {
        return match ($type) {
            ProviderType::Keycloak => __('Self-hosted Keycloak.', 'oidcauthentication'),
            ProviderType::EntraId => __('Microsoft Entra ID (formerly Azure AD) for Microsoft 365 organisations.', 'oidcauthentication'),
            ProviderType::Google => __('Google accounts and Google Workspace.', 'oidcauthentication'),
            ProviderType::Adfs => __('Active Directory Federation Services for on-premises Active Directory.', 'oidcauthentication'),
            ProviderType::Auth0 => __('Auth0 by Okta, a hosted identity platform.', 'oidcauthentication'),
            ProviderType::Generic => __('Any OpenID Provider supporting OpenID Connect Discovery.', 'oidcauthentication'),
            ProviderType::BareId => __('Managed Keycloak from Germany with passkeys, MFA and account self-service.', 'oidcauthentication'),
        };
    }
}
