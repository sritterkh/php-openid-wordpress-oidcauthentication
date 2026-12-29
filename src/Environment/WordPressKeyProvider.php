<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use Sritterkh\Jose\Jwk\JwkSet;
use Sritterkh\OAuth\Credential\DefaultKeyProvider;
use Sritterkh\OAuth\Credential\KeyProvider;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;

\defined('ABSPATH') || exit;

/**
 * Resolves the references of the default key provider ("env://", "file://", inline) plus secrets and keys encrypted
 * in the settings ("wp-encrypted://").
 */
final class WordPressKeyProvider implements KeyProvider
{
    private readonly DefaultKeyProvider $default;

    public function __construct(private readonly ?SecretEncryption $encryption = null)
    {
        $this->default = new DefaultKeyProvider();
    }

    public function keys(KeyReference $reference): JwkSet
    {
        if ($reference->scheme() === 'wp-encrypted') {
            $material = $this->encryption()->decrypt($reference->uri);
            $decrypted = KeyReference::fromString(str_starts_with($material, 'inline:') ? $material : 'inline:' . $material);
            $reference = $reference->passphrase !== null ? $decrypted->withPassphrase($reference->passphrase) : $decrypted;
        }
        if ($reference->passphrase !== null && $reference->passphrase->scheme() === 'wp-encrypted') {
            $reference = KeyReference::fromString($reference->uri)->withPassphrase(SecretReference::plain($this->secret($reference->passphrase)));
        }

        return $this->default->keys($reference);
    }

    public function secret(SecretReference $reference): string
    {
        if ($reference->scheme() === 'wp-encrypted') {
            return $this->encryption()->decrypt($reference->uri);
        }

        return $this->default->secret($reference);
    }

    private function encryption(): SecretEncryption
    {
        return $this->encryption ?? new SecretEncryption();
    }
}
