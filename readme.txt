=== Chevalier SSO for OpenID Connect ===
Contributors: sritterkh
Tags: openid connect, oidc, sso, login, keycloak
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: trunk
License: MIT
License URI: https://opensource.org/license/mit

Complete, secure-by-default single sign-on for OpenID Connect: PKCE, PAR, DPoP, logout and provisioning, with a security grade per provider.

== Description ==

Chevalier SSO signs users in to WordPress with any OpenID Provider: Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, Bare.ID, Okta, Zitadel, Authentik and others. It is built around three promises.

= Complete =

* Several providers at once, set up from presets on the settings page or defined in code (YAML or PHP).
* User provisioning: users are created and/or linked at the first login; profile fields, user meta and roles are mapped from claims of the ID token, the UserInfo response or JWT access tokens (e.g. Keycloak roles).
* Access conditions on claims decide who may sign in at all.
* Single logout in every variant: RP-initiated, back-channel and front-channel logout.
* Third-party initiated login, registration links and a shortcode for login buttons on any page.
* Password logins can be disabled for linked users, for roles or for everybody, with a break-glass constant.
* All client authentication methods: client secret (basic, post, JWT), private key JWT and mutual TLS.
* English and German.

= Secure by default =

* PKCE, issuer identification (RFC 9207), pushed authorization requests (when the provider supports them) and full ID token validation are always on; nothing has to be hardened by hand.
* Each provider page tests the connection and shows a security grade with findings and recommendations, so weak configurations are visible before users sign in.
* Users are matched by issuer and subject, never by a changeable attribute; linking by e-mail address is off by default and only uses addresses the provider marks as verified.
* Administrator privileges are never assigned without an explicit role mapping rule.
* Client secrets and pasted keys are stored encrypted with the keys and salts of `wp-config.php`, or referenced from environment variables and files.

= Modern =

* Follows the current best practice of OAuth 2.1 and RFC 9700 (OAuth 2.0 Security Best Current Practice).
* Optional security profiles for the highest requirements, including the FAPI 2.0 security profile.
* Sender-constrained tokens with DPoP or mutual TLS, signed request objects (by value or by reference).
* Built on a standalone, tested OpenID Connect library; the release archive contains it prefixed, so it cannot conflict with other plugins.

The plugin is open source and developed at [github.com/sritterkh/php-openid](https://github.com/sritterkh/php-openid), together with the libraries it is built on. The release archive contains them (in `vendor/`, prefixed to avoid conflicts with other plugins); `composer.json` lists them.

Chevalier SSO is an independent project and not affiliated with or endorsed by the OpenID Foundation. "OpenID" and "OpenID Connect" are trademarks of the OpenID Foundation; other product names are trademarks of their respective owners.

== Installation ==

1. Install the plugin from the plugin directory, or upload the release archive under *Plugins › Add New › Upload Plugin*, and activate it.
2. Under *Settings › OpenID Connect*, add a provider from a preset (Keycloak, Microsoft Entra ID, Google, AD FS, Auth0, Bare.ID or any OpenID Provider).
3. Register the redirect URI and the other URLs shown on the provider page at your provider, and enter the issuer, the client ID and the client secret or key.
4. The provider page connects to the provider and shows the negotiated configuration and a security grade with recommendations.
5. The login page now shows a button per provider. The shortcode `[chevalier_sso_login]` shows the buttons on any page.

Providers can also be defined in code, in a YAML or PHP file named by the constant `CHEVALIER_SSO_CONFIG` in `wp-config.php`; see the [documentation](https://sritterkh.github.io/php-openid/examples/wordpress/).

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

Yes, by default. The settings page can disable password logins for users with a linked identity, for certain roles, or for everybody (with the constant `CHEVALIER_SSO_ALLOW_PASSWORD_LOGIN` as break-glass access).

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

= Unreleased =
* Renamed to Chevalier SSO for OpenID Connect (slug, text domain and prefix `chevalier-sso`). Installations of the earlier archive `oidcauthentication` are not migrated: remove it, install this plugin and set up the providers again.
* New filter `chevalier_sso_pre_provision` to refuse logins before users are created or updated.

= 1.3.0 =
* Requires the current releases of the php-openid libraries; no changes of its own.

= 1.2.0 =
* The release archive sets the version of the stylesheets and scripts.

= 1.1.0 =
* First release.
