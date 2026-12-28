<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use SensitiveParameter;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Encrypts secrets stored in the settings and the login transaction cookies (libsodium secretbox, authenticated
 * encryption).
 *
 * The key is derived from the authentication keys and salts of wp-config.php, so database dumps alone do not reveal
 * client secrets. Changing those keys makes stored secrets unreadable; they must be entered again. Encrypted values
 * have the form "wp-encrypted://<base64url(nonce || ciphertext)>".
 */
final class SecretEncryption
{
    public const PREFIX = 'wp-encrypted://';

    private readonly string $key;

    /**
     * @param string|null $keyMaterial default: the "auth" salt of WordPress
     * @param string      $purpose     separates keys for different uses (stored secrets, transaction cookies, …)
     */
    public function __construct(#[SensitiveParameter] ?string $keyMaterial = null, string $purpose = 'secret-encryption')
    {
        $keyMaterial ??= wp_salt('auth');
        if (\strlen($keyMaterial) < 32) {
            throw ConfigurationException::invalid('The authentication keys and salts in wp-config.php must be set to store secrets.');
        }
        $this->key = hash_hmac('sha256', 'oidcauthentication:' . $purpose . ':v1', $keyMaterial, true);
    }

    /**
     * The encryption for short-lived login transactions, with a key separate from that of stored secrets.
     */
    public static function forTransactions(): self
    {
        return new self(null, 'transaction-cookie');
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(#[SensitiveParameter] string $secret): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . rtrim(strtr(base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key)), '+/', '-_'), '=');
    }

    /**
     * @throws ConfigurationException if the value is not an encrypted secret or was encrypted with another key
     */
    public function decrypt(string $encrypted): string
    {
        if (!self::isEncrypted($encrypted)) {
            throw ConfigurationException::invalid('The value is not an encrypted secret.');
        }

        $data = base64_decode(strtr(substr($encrypted, \strlen(self::PREFIX)), '-_', '+/'), true);
        if ($data === false || \strlen($data) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw ConfigurationException::invalid('The encrypted secret is malformed.');
        }

        $secret = sodium_crypto_secretbox_open(
            substr($data, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($data, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($secret === false) {
            throw ConfigurationException::invalid('The secret cannot be decrypted; were the keys and salts in wp-config.php changed?');
        }

        return $secret;
    }
}
