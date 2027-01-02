# Changelog

All notable changes to this plugin are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the plugin adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- **Breaking:** renamed to *Chevalier SSO for OpenID Connect* for the plugin directory of wordpress.org. Composer
  package `sritterkh/wordpress-chevalier-sso` (was `sritterkh/wordpress-oidcauthentication`), namespace
  `Sritterkh\WordPressChevalierSso`, slug, text domain, main file and archive folder `chevalier-sso`, prefix
  `chevalier_sso_` / `CHEVALIER_SSO_` / `chevalier-sso-` for options, user meta, transients, cookies, hooks, constants,
  the shortcode `[chevalier_sso_login]` and the endpoint actions (register the new redirect URIs at the providers).
  Nothing is migrated: installations of the earlier plugin remove it and set up the providers again.
- The requests of the plugin's endpoints carry only the parameters and cookies the endpoints read, sanitized; the URI
  is built from the home URL instead of the Host header.

### Added

- Filter `oidcauthentication_pre_provision`: refuses a login on the validated authentication before a user is created
  or updated.
- `build-release.sh --wordpress-org` builds the archive for the plugin directory without the bundled translations;
  the deployment to wordpress.org leaves them out too.

### Fixed

- A user created by a login that `oidcauthentication_authenticate` refuses is removed again.
- A pasted client key is no longer kept in the form values of a failed save (references still are).

## [1.3.0] - 2026-12-30

Released because `sritterkh/oauth-client` 1.3.0 and `sritterkh/integration-kit` 1.3.0 are required; no changes of
its own.

## [1.2.0] - 2026-12-29

### Fixed

- The release archive sets the version of the plugin's stylesheets and scripts (`Plugin::VERSION`) and checks that
  the plugin header, `readme.txt` and the code carry the same version.

### Changed

- Other php-openid packages are required with version ranges (e.g. `^1.1`) instead of the same version: a release
  tag only releases the packages it changes and their dependents.

## [1.1.0] - 2026-12-29

### Added

- OpenID Connect login on the login page (`wp-login.php`), with the shortcode `[oidcauthentication_login]`, several
  providers, and presets for Bare.ID, Keycloak, Microsoft Entra ID, AD FS, Google, Auth0 and generic providers.
- Providers maintained in the settings or defined in code (`OIDCAUTHENTICATION_CONFIG`, filter
  `oidcauthentication_providers`), using the array schema of `sritterkh/openid-connect`: security profiles
  (OAuth 2.1, FAPI 2.0), PAR, signed request objects (also by reference), DPoP and mutual TLS.
- User provisioning: create and/or link users (issuer + subject, optionally by verified e-mail address), claim mapping
  to profile fields and user meta, role mapping with synchronisation.
- Single logout: RP-initiated logout, back- and front-channel logout for all kinds of requests.
- Password logins can be disabled for linked users, for roles or for everybody, with a break-glass constant.
- Settings page *Settings › OpenID Connect*: presets, provider form with encrypted secrets, URLs to register,
  connection test, security grade with findings, negotiated configuration and public client keys, password login
  policy.
- Access conditions on claims (`provisioning.access`).
- Linked identities in the user profile for administrators, with manual linking and unlinking.
- English and German translations.
- Release archive with scoped dependencies (PHP-Scoper) for installations without Composer, tested by the
  integration tests.
- Endpoints as actions of `wp-login.php`: no rewrite rules, works with every permalink setting.
- Integration tests against a real WordPress on SQLite with an in-process OpenID Provider.
- Claims from one source in access conditions, mappings and the user identifier: `id_token:…`, `userinfo:…` and
  `access_token:…` (access tokens issued as JWT, read automatically when referenced), nested claims with dots, e.g.
  `access_token:realm_access.roles`.
- Release for the plugin directory of wordpress.org: the release archive passes the official Plugin Check (also in CI),
  contains `composer.json`, and is attached to GitHub releases and deployed to wordpress.org for release tags.
