=== OpenID Connect Authentication ===
Contributors: sritterkh
Tags: openid connect, oidc, sso, login, keycloak
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: trunk
License: MIT
License URI: https://opensource.org/license/mit

Sign in with Keycloak, Microsoft Entra ID, Google or any other OpenID Provider. Several providers, user provisioning and single logout.

== Description ==

Sign in to WordPress with any OpenID Provider: Keycloak, Bare.ID, Microsoft Entra ID, AD FS, Google, Auth0 and others.

* PKCE, issuer identification (RFC 9207), pushed authorization requests and full ID token validation are always on. OAuth 2.1 and FAPI 2.0 profiles, signed request objects, DPoP and mutual TLS are optional.
* Several providers, set up from presets on the settings page or defined in code, with connection test and security grade.
* Access conditions on claims; users are created and/or linked, profile fields and roles are mapped from claims.
* Claims from the ID token, the UserInfo response or the access token (JWT access tokens, e.g. Keycloak roles).
* English and German.
* Single logout: RP-initiated, back-channel and front-channel logout.
* Password logins can be disabled for linked users, for roles or for everybody.

The plugin is open source and developed at [github.com/sritterkh/php-openid](https://github.com/sritterkh/php-openid), together with the OpenID Connect libraries it is built on. The release archive contains the libraries (in `vendor/`, prefixed to avoid conflicts with other plugins); `composer.json` lists them.

== Installation ==

1. Install the plugin from the plugin directory, or upload the release archive under *Plugins › Add New › Upload Plugin*, and activate it.
2. Under *Settings › OpenID Connect*, add a provider from a preset (Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, Bare.ID or any OpenID Provider).
3. Register the redirect URI and the other URLs shown on the provider page at your provider, and enter the issuer, the client ID and the client secret or key.
4. The provider page connects to the provider and shows the negotiated configuration and a security grade with recommendations.
5. The login page now shows a button per provider. The shortcode `[oidcauthentication_login]` shows the buttons on any page.

Providers can also be defined in code, in a YAML or PHP file named by the constant `OIDCAUTHENTICATION_CONFIG` in `wp-config.php`; see the [documentation](https://sritterkh.github.io/php-openid/examples/wordpress/).

== Frequently Asked Questions ==

= Which providers are supported? =

Any OpenID Provider that implements OpenID Connect Discovery: Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, Bare.ID, Okta, Zitadel, Authentik and others. Several providers can be offered at the same time.

= How are users matched? =

By the issuer and the subject of the provider, which never change. Linking existing users by e-mail address is off by default and only uses addresses the provider marks as verified. New users can be created at the first login, or only users linked before may sign in.

= Can roles be assigned from the provider? =

Yes: role mapping rules on claims, e.g. groups, or Keycloak roles in the access token (`access_token:realm_access.roles = editor => editor`). Administrator privileges can be mapped, but are never assigned without such a rule.

= Where are client secrets stored? =

Encrypted in the database, with the keys and salts of `wp-config.php`. Secrets can also be references to environment variables or files (`env://NAME`, `file:///path`).

= Can I still log in with a password? =

Yes, by default. The settings page can disable password logins for users with a linked identity, for certain roles, or for everybody (with the constant `OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN` as break-glass access).

= Which PHP version is required? =

PHP 8.4 or later with the extensions `openssl` and `sodium`.

== Screenshots ==

1. The login page with a button per provider, next to the password login.

== External services ==

This plugin connects to the OpenID Providers (identity providers) that an administrator configures on the settings page or in code, for example your Keycloak server, Microsoft Entra ID or Google. It does not connect to any other service and sends no usage data.

* When a provider is used for the first time and periodically afterwards, the plugin downloads its public metadata and signing keys from the issuer URL configured by the administrator.
* When a user signs in, the browser is redirected to the provider. Afterwards, the plugin sends the authorization code together with the client ID and the client credentials to the provider's token endpoint, and fetches the user's claims (name, e-mail address and the claims configured at the provider) from its UserInfo endpoint.
* When a user signs out, the browser is redirected to the provider's logout endpoint with the user's ID token, so the session at the provider ends as well (if enabled).
* The test on the settings page connects to the provider to show the negotiated configuration.

Which data the provider processes, and under which terms, is decided by the provider you configure; see its terms of service and privacy policy (for example [Microsoft](https://www.microsoft.com/en-us/privacy/privacystatement), [Google](https://policies.google.com/privacy); self-hosted providers such as Keycloak are operated by you).

== Changelog ==

= 1.3.0 =
* Requires the current releases of the php-openid libraries; no changes of its own.

= 1.2.0 =
* The release archive sets the version of the stylesheets and scripts.

= 1.1.0 =
* First release.
