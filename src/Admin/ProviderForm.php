<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Admin;

use Closure;
use Sritterkh\IntegrationKit\Mapping\LineFormat;

\defined('ABSPATH') || exit;

/**
 * Converts between the provider form of the settings page and the provider configuration (array schema).
 *
 * Credential fields only apply to the authentication methods that use them, as the form shows them: the client secret
 * for "auto" and "client_secret_*", the client key for "auto" and "private_key_jwt" (and for signed request objects
 * with certificate authentication), the client certificate for certificate authentication or certificate-bound
 * tokens. Empty secret fields keep the stored value.
 */
final class ProviderForm
{
    public const SECRET_METHODS = ['auto', 'client_secret_basic', 'client_secret_post', 'client_secret_jwt'];
    public const KEY_METHODS = ['auto', 'private_key_jwt'];
    public const CERTIFICATE_METHODS = ['tls_client_auth', 'self_signed_tls_client_auth'];

    private function __construct() {}

    /**
     * @param array<array-key, mixed>   $input    the submitted form values
     * @param array<array-key, mixed>   $existing the stored configuration, for secrets left empty
     * @param Closure(string): string $protect  stores a secret or key material (e.g. encrypts it); references are kept
     *
     * @return array<string, mixed>
     */
    public static function toConfig(array $input, array $existing, Closure $protect): array
    {
        $string = static fn(string $field): string => \is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        $flag = static fn(string $field): bool => ($input[$field] ?? null) === '1' || ($input[$field] ?? null) === true;
        $list = static function (string $field) use ($string): array {
            $parts = preg_split('/[\s,]+/', $string($field));

            return array_values(array_filter(array_map('trim', $parts === false ? [] : $parts), static fn(string $value): bool => $value !== ''));
        };
        /** @param list<string> $path */
        $old = static function (array $path) use ($existing): ?string {
            $value = $existing;
            foreach ($path as $key) {
                $value = \is_array($value) && \is_string($key) ? ($value[$key] ?? null) : null;
            }

            return \is_string($value) && $value !== '' ? $value : null;
        };
        /** @param list<string> $path */
        $secret = static function (string $field, array $path) use ($string, $old, $protect): ?string {
            $value = $string($field);
            if ($value === '') {
                return $old($path);
            }

            return self::isReference($value) ? $value : $protect($value);
        };

        $method = $string('authentication_method') !== '' ? $string('authentication_method') : 'auto';
        $requestObjects = $string('request_objects');
        $binding = $string('token_binding');
        $usesKey = \in_array($method, self::KEY_METHODS, true) || (\in_array($method, self::CERTIFICATE_METHODS, true) && $requestObjects !== '');
        $usesCertificate = \in_array($method, self::CERTIFICATE_METHODS, true) || $binding === 'mtls';

        $authentication = ['method' => $method];
        if (\in_array($method, self::SECRET_METHODS, true) && ($value = $secret('client_secret', ['client', 'authentication', 'secret'])) !== null) {
            $authentication['secret'] = $value;
        }
        if ($usesKey && ($key = self::key($string('client_key'), $old(['client', 'authentication', 'key']), $protect)) !== null) {
            $authentication['key'] = $key;
            if (($passphrase = $secret('client_key_passphrase', ['client', 'authentication', 'key_passphrase'])) !== null) {
                $authentication['key_passphrase'] = $passphrase;
            }
        }

        $extensions = [];
        if ($requestObjects !== '') {
            $extensions['jar'] = isset($authentication['key']) ? array_filter(['key' => $authentication['key'], 'key_passphrase' => $authentication['key_passphrase'] ?? null], static fn(?string $value): bool => $value !== null) : [];
            if ($requestObjects === 'reference') {
                $extensions['jar']['by_reference'] = true;
            }
        }
        if (\in_array($binding, ['dpop_required', 'dpop_optional'], true)) {
            $extensions['dpop'] = ['required' => $binding === 'dpop_required'];
        }
        if ($usesCertificate && ($string('tls_certificate') !== '' || $string('tls_key') !== '')) {
            $extensions['mtls'] = array_filter([
                'certificate' => $string('tls_certificate'),
                'key' => $string('tls_key'),
                'passphrase' => $secret('tls_key_passphrase', ['extensions', 'mtls', 'passphrase']),
            ], static fn(?string $value): bool => $value !== null);
        }

        $claimMapping = [];
        foreach (LineFormat::pairs($string('claim_mapping')) as [$field, $claim]) {
            $claimMapping[$field] = $claim;
        }
        $provisioning = [
            'mode' => $string('provisioning_mode') !== '' ? $string('provisioning_mode') : 'create_and_link',
            'link_by_verified_email' => $flag('link_by_verified_email'),
            'default_role' => $string('default_role') !== '' ? $string('default_role') : null,
            'role_mapping' => array_map(static fn(array $rule): array => ['claim' => $rule['claim'], 'value' => $rule['value'], 'role' => $rule['target']], LineFormat::rules($string('role_mapping'))),
            'role_sync' => $flag('role_sync') ? 'sync' : 'add',
            'access' => [
                'match' => $string('access_match') === 'all' ? 'all' : 'any',
                'rules' => array_map(static fn(array $pair): array => ['claim' => $pair[0], 'value' => $pair[1]], LineFormat::pairs($string('access_rules'))),
            ],
        ];
        if ($claimMapping !== []) {
            $provisioning['claim_mapping'] = $claimMapping;
        }
        if ($string('username_claim') !== '') {
            $provisioning['username_claim'] = $string('username_claim');
        }

        $config = [
            'title' => $string('title'),
            'type' => $string('type') !== '' ? $string('type') : 'generic',
            'enabled' => $flag('enabled'),
            'button_label' => $string('button_label'),
            'login_form' => $flag('login_form'),
            'logout_at_provider' => $flag('logout_at_provider'),
            'issuer' => $string('issuer'),
            'client' => ['id' => $string('client_id'), 'authentication' => $authentication],
            'scopes' => $list('scopes'),
            'profiles' => array_values(array_intersect(array_filter(\is_array($input['profiles'] ?? null) ? $input['profiles'] : [], is_string(...)), ['oauth21', 'fapi2-security', 'legacy'])),
            'settings' => ['pushed_authorization_requests' => $flag('pushed_authorization_requests')],
            'provisioning' => $provisioning,
        ];
        if ($extensions !== []) {
            $config['extensions'] = $extensions;
        }

        return $config;
    }

    /**
     * The form values of a stored configuration. Secrets are never sent to the browser; `*_stored` tells whether one
     * exists.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<string, mixed>
     */
    public static function toInput(array $config): array
    {
        /** @param list<string> $path */
        $get = static function (array $path, mixed $default = null) use ($config): mixed {
            $value = $config;
            foreach ($path as $key) {
                if (!\is_array($value) || !\is_string($key) || !\array_key_exists($key, $value)) {
                    return $default;
                }
                $value = $value[$key];
            }

            return $value;
        };
        /** @param list<string> $path */
        $text = static fn(array $path): string => \is_string($get($path)) ? $get($path) : '';
        $jar = $get(['extensions', 'jar']);
        $dpop = $get(['extensions', 'dpop']);
        $mtls = $get(['extensions', 'mtls']);
        $method = $text(['client', 'authentication', 'method']);
        $key = $text(['client', 'authentication', 'key']);

        $claimMapping = $get(['provisioning', 'claim_mapping']);
        $roleMapping = $get(['provisioning', 'role_mapping'], []);
        $access = $get(['provisioning', 'access'], []);
        $accessRules = \is_array($access) && \is_array($access['rules'] ?? null) ? $access['rules'] : (\is_array($access) && array_is_list($access) ? $access : []);

        return [
            'type' => $text(['type']) !== '' ? $text(['type']) : 'generic',
            'title' => $text(['title']),
            'button_label' => $text(['button_label']),
            'enabled' => $get(['enabled'], true) !== false,
            'login_form' => $get(['login_form'], true) !== false,
            'logout_at_provider' => $get(['logout_at_provider'], true) !== false,
            'issuer' => $text(['issuer']),
            'client_id' => $text(['client', 'id']),
            'authentication_method' => $method !== '' ? $method : 'auto',
            'client_secret_stored' => $text(['client', 'authentication', 'secret']) !== '',
            'client_key' => self::isReference($key) ? $key : '',
            'client_key_stored' => $key !== '',
            'client_key_passphrase_stored' => $text(['client', 'authentication', 'key_passphrase']) !== '',
            'scopes' => implode(' ', array_filter(\is_array($get(['scopes'])) ? $get(['scopes']) : [], is_string(...))),
            'profiles' => array_values(array_filter(\is_array($get(['profiles'])) ? $get(['profiles']) : [], is_string(...))),
            'pushed_authorization_requests' => $get(['settings', 'pushed_authorization_requests'], true) !== false,
            'request_objects' => \is_array($jar) ? (($jar['by_reference'] ?? false) === true ? 'reference' : 'value') : '',
            'token_binding' => \is_array($dpop) ? (($dpop['required'] ?? true) !== false ? 'dpop_required' : 'dpop_optional') : (\is_array($mtls) && !\in_array($method, self::CERTIFICATE_METHODS, true) ? 'mtls' : ''),
            'tls_certificate' => \is_array($mtls) && \is_string($mtls['certificate'] ?? null) ? $mtls['certificate'] : '',
            'tls_key' => \is_array($mtls) && \is_string($mtls['key'] ?? null) ? $mtls['key'] : '',
            'tls_key_passphrase_stored' => \is_array($mtls) && \is_string($mtls['passphrase'] ?? null) && $mtls['passphrase'] !== '',
            'provisioning_mode' => $text(['provisioning', 'mode']) !== '' ? $text(['provisioning', 'mode']) : 'create_and_link',
            'link_by_verified_email' => $get(['provisioning', 'link_by_verified_email']) === true,
            'default_role' => $text(['provisioning', 'default_role']),
            'access_match' => \is_array($access) && ($access['match'] ?? null) === 'all' ? 'all' : 'any',
            'access_rules' => LineFormat::formatPairs(self::pairs($accessRules, 'claim', 'value')),
            'claim_mapping' => \is_array($claimMapping) ? LineFormat::formatPairs(self::mapPairs($claimMapping)) : '',
            'role_mapping' => LineFormat::formatRules(self::rules(\is_array($roleMapping) ? $roleMapping : [])),
            'role_sync' => $get(['provisioning', 'role_sync']) === 'sync',
            'username_claim' => $text(['provisioning', 'username_claim']),
        ];
    }

    /**
     * References are stored as they are; anything else is a secret or key material.
     */
    public static function isReference(string $value): bool
    {
        return preg_match('#^(env|file|wp-encrypted)://#', $value) === 1 || str_starts_with($value, 'plain:');
    }

    /**
     * Key material (PEM or JWK) is protected; a file or environment reference is stored as it is.
     *
     * @param Closure(string): string $protect
     */
    private static function key(string $value, ?string $stored, Closure $protect): ?string
    {
        if ($value === '') {
            return $stored;
        }

        return self::isReference($value) ? $value : $protect($value);
    }

    /**
     * @param array<array-key, mixed> $items
     *
     * @return list<array{string, string}>
     */
    private static function pairs(array $items, string $left, string $right): array
    {
        $pairs = [];
        foreach ($items as $item) {
            if (\is_array($item) && \is_string($item[$left] ?? null) && \is_scalar($item[$right] ?? null)) {
                $pairs[] = [$item[$left], \is_bool($item[$right]) ? ($item[$right] ? 'true' : 'false') : (string) $item[$right]];
            }
        }

        return $pairs;
    }

    /**
     * @param array<array-key, mixed> $mapping
     *
     * @return list<array{string, string}>
     */
    private static function mapPairs(array $mapping): array
    {
        $pairs = [];
        foreach ($mapping as $field => $claim) {
            if (\is_string($field) && \is_string($claim)) {
                $pairs[] = [$field, $claim];
            }
        }

        return $pairs;
    }

    /**
     * @param array<array-key, mixed> $rules
     *
     * @return list<array{claim: string, value: string, target: string}>
     */
    private static function rules(array $rules): array
    {
        $result = [];
        foreach ($rules as $rule) {
            if (\is_array($rule) && \is_string($rule['claim'] ?? null) && \is_string($rule['value'] ?? null) && \is_string($rule['role'] ?? null)) {
                $result[] = ['claim' => $rule['claim'], 'value' => $rule['value'], 'target' => $rule['role']];
            }
        }

        return $result;
    }
}
