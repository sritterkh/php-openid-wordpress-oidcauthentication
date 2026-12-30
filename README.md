# OpenID Connect Authentication for WordPress

OpenID Connect login for WordPress: several providers, user provisioning, single logout, pushed authorization requests
and security profiles.

[![CI](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml)
[![WordPress](https://img.shields.io/badge/WordPress-6.8%20%E2%80%93%207.2-blue.svg?logo=wordpress)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.4-777bb4.svg?logo=php)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

Part of [php-openid](https://github.com/sritterkh/php-openid). Plugin slug and text domain: `oidcauthentication`.

> [!NOTE]
> Submitted to the plugin directory of wordpress.org; until it is approved, install the release archive from the
> [GitHub releases](https://github.com/sritterkh/php-openid/releases) or with Composer
> (`composer require sritterkh/wordpress-oidcauthentication`).

> [!NOTE]
> This is a read-only split of the php-openid monorepository. Please open issues and pull requests
> [there](https://github.com/sritterkh/php-openid).

## Installation

```bash
composer require sritterkh/wordpress-oidcauthentication
```

Without Composer, install the release archive `oidcauthentication-<version>.zip` (*Plugins › Add New › Upload
Plugin*). Its dependencies are scoped into the namespace `OidcAuthenticationVendor` with
[PHP-Scoper](https://github.com/humbug/php-scoper), so other plugins can use other versions of them. Build it from the
monorepository with:

```bash
packages/wordpress-oidcauthentication/.build/build-release.sh 1.0.0
```

The workflow *WordPress release archive* builds the archive on every change and runs the integration tests against
it (`OIDCAUTHENTICATION_PLUGIN_DIR=<unpacked archive> vendor/bin/phpunit -c phpunit.integration.xml.dist
--exclude-group library-types`).

## Settings

Under *Settings › OpenID Connect*, administrators add providers from presets (Keycloak, Microsoft Entra ID, Google,
AD FS, Auth0, any OpenID Provider, Bare.ID), see the URLs to register at the provider, test the connection and get a
security grade with findings, the negotiated configuration and the public client keys. Secrets and pasted keys are
stored encrypted with the keys and salts of `wp-config.php`; references (`env://`, `file://`) are stored as they are.
The page also sets who may still sign in with a password.

## Providers as code

In `wp-config.php`:

```php
define('OIDCAUTHENTICATION_CONFIG', '/var/www/config/oidcauthentication.yaml');
```

```yaml
providers:
  company:
    type: keycloak
    title: Company login
    button_label: Sign in with your company account
    issuer: https://id.example.com/realms/main
    client:
      id: wordpress
      authentication:
        method: auto
        secret: 'env://OIDC_CLIENT_SECRET'
    scopes: [profile, email]
    profiles: [oauth21]
    provisioning:
      mode: create_and_link          # or: create, link
      link_by_verified_email: false
      default_role: subscriber
      claim_mapping: { email: email, first_name: given_name, last_name: family_name, display_name: name }
      role_mapping:
        - { claim: groups, value: wp-editors, role: editor }
      role_sync: sync
```

Alternatively, return the same structure from a PHP file, or add providers with the filter
`oidcauthentication_providers`. The protocol options (security profiles, PAR, `extensions.jar` with `by_reference`,
`extensions.dpop`, `extensions.mtls`, …) are those of [`sritterkh/openid-connect`](https://github.com/sritterkh/php-openid-openid-connect).

Register these URLs at the provider (`{provider}` is the key below `providers`):

| Purpose | URL |
|---|---|
| Redirect URI | `https://example.com/wp-login.php?action=oidcauthentication-callback&provider={provider}` |
| Post-logout redirect URI | `…?action=oidcauthentication-logged-out&provider={provider}` |
| Back-channel logout | `…?action=oidcauthentication-backchannel-logout&provider={provider}` |
| Front-channel logout | `…?action=oidcauthentication-frontchannel-logout&provider={provider}` |
| Initiate login URI | `…?action=oidcauthentication-initiate&provider={provider}` |
| Request URIs (JAR by reference) | `…?action=oidcauthentication-request-object&provider={provider}&id=` |

## Protocol options

Most options have a field on the settings page; providers as code take the full array schema of
`sritterkh/openid-connect`. Options that only exist in code are marked.

| Feature | Settings page | Providers as code |
|---|---|---|
| Client authentication | *Client authentication* (*Automatic* negotiates) with *Client secret*, *Client private key* or *Client certificate (mutual TLS)* | `client.authentication.method`, `secret`, `key`, `key_passphrase` |
| Mutual TLS (client certificate, certificate-bound tokens) | *Client certificate (mutual TLS)*; *Sender-constrained tokens*: Mutual TLS | `extensions.mtls`: `certificate`, `key`, `passphrase` |
| Pushed authorization requests | *Pushed authorization requests* | `settings.pushed_authorization_requests`; code only: `settings.require_pushed_authorization_requests` |
| Signed request objects | *Signed request objects*: signed, or signed by reference | `extensions.jar`: `key`, `key_passphrase`, `by_reference` |
| DPoP | *Sender-constrained tokens*: DPoP, required or when supported | `extensions.dpop`: `required` |
| Issuer identification (RFC 9207) | automatic | code only: `settings.require_issuer_parameter: true` |
| Security profiles | *Security profiles*: OAuth 2.1, FAPI 2.0, Legacy | `profiles: [oauth21]`, `fapi2-security`, `legacy` |
| Encrypted ID tokens and UserInfo | – | code only: `openid_connect.id_token_decryption`: `key`, `key_passphrase`, `algorithms`, `content_algorithms` |
| Authentication age | – | code only: `openid_connect.default_max_age`, `require_auth_time` |
| Sign-up at the provider | – | link to `wp-login.php?action=oidcauthentication-login&provider={provider}&register=1` |

All features with their specifications and conformance tests: [features](https://sritterkh.github.io/php-openid/features/).

## Login

- Buttons on the login page for every enabled provider (`login_form: false` hides one).
- Shortcode: `[oidcauthentication_login provider="company" redirect_to="/members/"]`.
- Errors are shown on the login page; details are logged (`WP_DEBUG_LOG`, action `oidcauthentication_log`).

The login does not run through the `authenticate` filter, whose CAPTCHA and password plugins expect the login form.
Refuse logins with the filter `oidcauthentication_authenticate` (return a `WP_Error`); `wp_login` fires as usual.

## Users

Access conditions on claims decide who may sign in at all (`provisioning.access`, e.g. `groups = editors`; any or all
conditions). Identities (issuer + subject) are linked to users in user meta; administrators see them in the section
*Single sign-on* of the user profile, where they can unlink them or link an identity manually. Mapped profile fields, user meta (`meta.<key>`) and
roles are updated at every login. Passwords, capabilities and session data can never be set from claims, and e-mail
addresses marked as unverified are not taken over.

Claims come from the ID token and the UserInfo response combined. A prefix takes a claim from one source:
`id_token:groups`, `userinfo:groups` or `access_token:roles`. Claims of the access token are available if the provider
issues access tokens as JWT (RFC 9068), e.g. Keycloak's `access_token:realm_access.roles` or the `roles` of Microsoft
Entra ID; they are then read automatically and verified with the keys of the provider. Nested claims are addressed
with dots; a claim whose name contains dots itself (a URL) takes precedence.

```php
'provisioning' => [
    'access' => [['claim' => 'access_token:realm_access.roles', 'value' => 'wordpress']],
    'role_mapping' => [['claim' => 'access_token:realm_access.roles', 'value' => 'editor', 'role' => 'editor']],
    'claim_mapping' => ['email' => 'email', 'meta.department' => 'userinfo:department'],
],
```

## Logout

- Logging out of WordPress ends the session at the provider (RP-initiated logout), unless `logout_at_provider: false`.
- Back- and front-channel logouts end the WordPress sessions belonging to the provider session at their next request,
  whether that is a page view, the admin, the REST API or AJAX.

## Password logins

Option `oidcauthentication_settings` → `password_login`: `allowed`, `disabled_for_linked_users`,
`disabled_for_roles` (with `password_login_roles`) or `disabled`. Application passwords are not affected. In an
emergency, `define('OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN', true);` allows password logins again.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `oidcauthentication_providers` | filter | providers defined in code |
| `oidcauthentication_authenticate` | filter | refuse a login (`WP_Error`) |
| `oidcauthentication_remember` | filter | persistent login cookie (default: session cookie) |
| `oidcauthentication_environment` | filter | replace HTTP client, cache, clock or logger |
| `oidcauthentication_login` | action | after a login (user, provider, validated result) |
| `oidcauthentication_log` | action | log entries (level, message, context) |

## Tests

```bash
composer install
vendor/bin/phpunit -c phpunit.integration.xml.dist
```

The integration tests install WordPress (`roots/wordpress-no-content`) with the SQLite database integration into a
temporary directory and run the complete flows against the in-process OpenID Provider of `sritterkh/oauth-test-kit`.

## Trademarks

The provider logos in `assets/icons/` are trademarks of their respective owners and are not covered by the MIT license
of this plugin. They are used only to identify the providers.

## License

MIT, see [LICENSE](LICENSE).
