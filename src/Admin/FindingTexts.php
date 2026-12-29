<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Admin;

use Sritterkh\OAuth\Security\Finding;
use ValueError;

\defined('ABSPATH') || exit;

/**
 * The texts of the security assessment in the language of the site. The keys are the translation keys of the
 * findings ({@see Finding::messageKey()}, {@see Finding::recommendationKey()}); findings without a text here keep the
 * English text of the library.
 */
final class FindingTexts
{
    private function __construct() {}

    /**
     * @return array{rating: string, message: string, recommendation: string|null}
     */
    public static function of(Finding $finding): array
    {
        $texts = self::texts();
        $recommendationKey = $finding->recommendationKey();

        return [
            'rating' => $texts['rating.' . $finding->rating->value] ?? $finding->rating->value,
            'message' => self::format($texts['finding.' . $finding->messageKey()] ?? null, $finding->parameters) ?? $finding->message,
            'recommendation' => $recommendationKey === null ? null : (self::format($texts['finding.' . $recommendationKey . '.recommendation'] ?? null, $finding->parameters) ?? $finding->recommendation),
        ];
    }

    /**
     * @param list<string> $parameters
     */
    private static function format(?string $text, array $parameters): ?string
    {
        if ($text === null) {
            return null;
        }
        try {
            return $parameters === [] ? $text : vsprintf($text, $parameters);
        } catch (ValueError) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    private static function texts(): array
    {
        return [
            'rating.excellent' => __('excellent', 'oidcauthentication'),
            'rating.good' => __('good', 'oidcauthentication'),
            'rating.acceptable' => __('acceptable', 'oidcauthentication'),
            'rating.weak' => __('weak', 'oidcauthentication'),
            'rating.insecure' => __('insecure', 'oidcauthentication'),
            // translators: %s: the reason
            'finding.server.unusable' => __('The authorization server cannot be used: %s', 'oidcauthentication'),
            'finding.server.unusable.recommendation' => __('Check the issuer and the server configuration.', 'oidcauthentication'),
            'finding.profile.legacy' => __('The legacy profile disables current best practice (e.g. mandatory PKCE and TLS).', 'oidcauthentication'),
            'finding.profile.legacy.recommendation' => __('Use the baseline or a stricter profile once the authorization server supports it.', 'oidcauthentication'),
            // translators: %s: the names of the security profiles
            'finding.profile.strict' => __('Strict security profiles are active (%s).', 'oidcauthentication'),
            'finding.profile.baseline' => __('The baseline profile (OAuth 2.0 Security Best Current Practice) is active.', 'oidcauthentication'),
            'finding.profile.baseline.recommendation' => __('Consider the OAuth 2.1 profile or a stricter one such as FAPI 2.0 for sensitive applications.', 'oidcauthentication'),
            // translators: %s: a URL
            'finding.transport.plain_http' => __('"%s" does not use TLS.', 'oidcauthentication'),
            'finding.transport.plain_http.recommendation' => __('Use https for all endpoints and redirect URIs.', 'oidcauthentication'),
            'finding.transport.loopback_http' => __('Plain HTTP is used on loopback addresses, which is acceptable for local development only.', 'oidcauthentication'),
            'finding.transport.loopback_http.recommendation' => __('Use https for all non-local deployments.', 'oidcauthentication'),
            'finding.transport.tls' => __('All endpoints and redirect URIs use TLS.', 'oidcauthentication'),
            'finding.pkce.disabled' => __('PKCE is not used: authorization codes can be injected or stolen.', 'oidcauthentication'),
            'finding.pkce.disabled.recommendation' => __('Use an authorization server supporting PKCE with S256.', 'oidcauthentication'),
            // translators: %s: the PKCE method
            'finding.pkce.used' => __('PKCE is used with %s.', 'oidcauthentication'),
            'finding.pkce.used.recommendation' => __('Use S256; "plain" does not protect against interception.', 'oidcauthentication'),
            'finding.issuer_identification.enforced' => __('Authorization responses must identify their issuer (mix-up attack protection).', 'oidcauthentication'),
            'finding.issuer_identification.missing' => __('The authorization server does not advertise issuer identification in authorization responses.', 'oidcauthentication'),
            'finding.issuer_identification.missing.recommendation' => __('Enable RFC 9207 support at the authorization server, especially when several servers are used.', 'oidcauthentication'),
            // translators: %s: a signature algorithm
            'finding.token_signing_algorithms.weakest' => __('Tokens signed with %s are accepted.', 'oidcauthentication'),
            'finding.token_signing_algorithms.weakest.recommendation' => __('Restrict the accepted algorithms to PS256, ES256 or EdDSA if the server supports them.', 'oidcauthentication'),
            // translators: %1$s: the name of the setting, %2$s: a number of seconds
            'finding.setting' => __('The setting "%1$s" is %2$s seconds.', 'oidcauthentication'),
            'finding.setting.recommendation' => __('Reduce the value to limit the window for replay and stale transactions.', 'oidcauthentication'),
            'finding.tokens.dpop' => __('Access and refresh tokens are bound to a key of the client (DPoP): stolen tokens cannot be used.', 'oidcauthentication'),
            'finding.tokens.mtls' => __('Access tokens are bound to the TLS client certificate: stolen tokens cannot be used.', 'oidcauthentication'),
            'finding.tokens.mtls_unbound' => __('The client presents a certificate, but the server does not issue certificate-bound access tokens.', 'oidcauthentication'),
            'finding.tokens.mtls_unbound.recommendation' => __('Enable certificate-bound access tokens at the server or use DPoP.', 'oidcauthentication'),
            'finding.tokens.bearer' => __('Access tokens are bearer tokens: whoever obtains them can use them.', 'oidcauthentication'),
            'finding.tokens.bearer.supported.recommendation' => __('The server supports sender-constrained tokens: enable DPoP or mTLS.', 'oidcauthentication'),
            'finding.tokens.bearer.unsupported.recommendation' => __('Use sender-constrained tokens (DPoP or mTLS) when the server supports them.', 'oidcauthentication'),
            'finding.authorization_request.jar_unsigned' => __('Request objects are unsigned ("alg": "none") and protect nothing.', 'oidcauthentication'),
            'finding.authorization_request.jar_unsigned.recommendation' => __('Sign request objects with the client key.', 'oidcauthentication'),
            'finding.authorization_request.jar' => __('Authorization requests are signed request objects: their integrity and origin are verified by the server.', 'oidcauthentication'),
            'finding.authorization_request.par' => __('Authorization requests are pushed to the server; the browser only carries a reference.', 'oidcauthentication'),
            'finding.authorization_request.par_disabled' => __('Pushed authorization requests are disabled.', 'oidcauthentication'),
            'finding.authorization_request.par_disabled.recommendation' => __('Enable PAR to keep authorization request parameters out of the browser.', 'oidcauthentication'),
            'finding.authorization_request.par_unsupported' => __('The server does not support pushed authorization requests.', 'oidcauthentication'),
            'finding.authorization_request.par_unsupported.recommendation' => __('Enable PAR (RFC 9126) at the authorization server if possible.', 'oidcauthentication'),
            'finding.authorization_request.par_when_supported' => __('Pushed authorization requests are used if the server supports them.', 'oidcauthentication'),
            // translators: %s: the client authentication method
            'finding.client_authentication' => __('The client authenticates with "%s".', 'oidcauthentication'),
            'finding.client_authentication.none.recommendation' => __('Server-side applications are confidential clients: register a key and use private_key_jwt.', 'oidcauthentication'),
            'finding.client_authentication.shared_secret.recommendation' => __('Use private_key_jwt: no shared secret has to be stored or transmitted.', 'oidcauthentication'),
            // translators: %s: a signature algorithm
            'finding.client_assertion_algorithm' => __('Client assertions are signed with %s.', 'oidcauthentication'),
            // translators: %s: a number of bytes
            'finding.client_secret.short' => __('The client secret has only %s bytes.', 'oidcauthentication'),
            'finding.client_secret.short.recommendation' => __('Use a randomly generated secret of at least 32 bytes.', 'oidcauthentication'),
            // translators: %s: a number of bits
            'finding.client_key.rsa_2048' => __('The client key is an RSA key with %s bits.', 'oidcauthentication'),
            'finding.client_key.rsa_2048.recommendation' => __('RSA keys of at least 3072 bits or elliptic curve keys are recommended beyond 2030.', 'oidcauthentication'),
            // translators: %s: the reason
            'finding.client_credentials.unresolvable' => __('The client credentials cannot be resolved: %s', 'oidcauthentication'),
            'finding.client_credentials.unresolvable.recommendation' => __('Check the key and secret references.', 'oidcauthentication'),
            // translators: %s: a signature algorithm
            'finding.id_token.algorithm_pinned' => __('ID tokens are only accepted when signed with the registered algorithm %s.', 'oidcauthentication'),
            // translators: %s: the audiences
            'finding.id_token.additional_audiences' => __('ID tokens may also be addressed to %s.', 'oidcauthentication'),
            'finding.id_token.additional_audiences.recommendation' => __('Only trust additional audiences that are part of the same application.', 'oidcauthentication'),
            'finding.id_token.encrypted' => __('ID tokens must be encrypted to the client.', 'oidcauthentication'),
            'finding.userinfo.signing_available' => __('The provider can sign UserInfo responses.', 'oidcauthentication'),
            'finding.userinfo.signing_available.recommendation' => __('Register a signed UserInfo response ("userinfo_signed_response_alg") to protect the claims end to end.', 'oidcauthentication'),
        ];
    }
}
