=== OpenID Connect Authentication ===
Contributors: sritterkh
Tags: openid connect, oidc, sso, login, keycloak
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: trunk
License: MIT
License URI: https://opensource.org/license/mit

OpenID Connect login for WordPress: secure by default, with pushed authorization requests, security profiles, several providers, user provisioning and single logout.

== Description ==

Sign in to WordPress with any OpenID Provider: Keycloak, Bare.ID, Microsoft Entra ID, AD FS, Google, Auth0 and others.

* Secure by default: PKCE, issuer identification (RFC 9207), pushed authorization requests, complete ID token validation; optional OAuth 2.1 and FAPI 2.0 profiles, signed request objects, DPoP and mutual TLS.
* Several providers, set up from presets on the settings page or defined in code, with connection test and security grade.
* Access conditions on claims; users are created and/or linked, profile fields and roles are mapped from claims.
* Claims from the ID token, the UserInfo response or the access token (JWT access tokens, e.g. Keycloak roles).
* English and German.
* Single logout: RP-initiated, back-channel and front-channel logout.
* Password logins can be disabled for linked users, for roles or for everybody.

The plugin is under development and not yet released.

== Changelog ==

= Unreleased =
* First version.
