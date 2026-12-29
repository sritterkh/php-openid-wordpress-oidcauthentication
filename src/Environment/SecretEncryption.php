<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use SensitiveParameter;
use Sritterkh\IntegrationKit\Crypto\SecretBox;
use Sritterkh\OAuth\Exception\ConfigurationException;

\defined('ABSPATH') || exit;

/**
 * Encrypts secrets stored in the settings and the login cookies (libsodium secretbox, authenticated encryption).
 *
 * The key is derived from the authentication keys and salts of wp-config.php, so database dumps alone do not reveal
 * client secrets. Changing those keys makes stored secrets unreadable; they must be entered again. Encrypted values
 * have the form "wp-encrypted://<base64url(nonce || ciphertext)>".
 */
final class SecretEncryption
{
    public const PREFIX = 'wp-encrypted://';

    private readonly SecretBox $box;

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
        $this->box = new SecretBox($keyMaterial, $purpose, self::PREFIX, keyChanged: 'The secret cannot be decrypted; were the keys and salts in wp-config.php changed?');
    }

    /**
     * The encryption for short-lived login transactions, with a key separate from that of stored secrets.
     */
    public static function forTransactions(): self
    {
        return new self(null, 'transaction-cookie');
    }

    public function box(): SecretBox
    {
        return $this->box;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(#[SensitiveParameter] string $secret): string
    {
        return $this->box->encrypt($secret);
    }

    /**
     * @throws ConfigurationException if the value is not an encrypted secret or was encrypted with another key
     */
    public function decrypt(string $encrypted): string
    {
        return $this->box->decrypt($encrypted);
    }
}
