<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OAuth\Exception\ProfileViolationException;
use Sritterkh\OAuth\Extension\ExtensionRegistry;
use Sritterkh\OAuth\Jar\Jar;
use Sritterkh\OAuth\Jar\RequestObjectPublisher;
use Sritterkh\OAuth\Mtls\Mtls;
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;
use Sritterkh\WordPressOidcAuthentication\Environment\WordPressHttpClient;

\defined('ABSPATH') || exit;

/**
 * A login provider, from the settings page or from code.
 *
 * The protocol part uses the array schema of sritterkh/openid-connect; WordPress adds title, type, button label,
 * login form display, logout behaviour and provisioning.
 */
final class Provider
{
    public const SOURCE_SETTINGS = 'settings';
    public const SOURCE_CODE = 'code';

    private const WORDPRESS_KEYS = ['title', 'type', 'enabled', 'button_label', 'login_form', 'logout_at_provider', 'provisioning'];

    /**
     * @param array<string, mixed> $protocol openid-connect array configuration without redirect URIs
     */
    private function __construct(
        public readonly string $identifier,
        public readonly string $title,
        public readonly string $source,
        public readonly ProviderType $type,
        public readonly bool $enabled,
        public readonly string $buttonLabel,
        public readonly bool $showOnLoginForm,
        public readonly bool $logoutAtProvider,
        public readonly ProvisioningOptions $provisioning,
        private readonly array $protocol,
    ) {}

    /**
     * @param array<array-key, mixed> $config
     *
     * @throws ConfigurationException    if WordPress-specific values are invalid
     * @throws ProfileViolationException if the protocol configuration violates its security profiles
     */
    public static function fromArray(string $identifier, array $config, string $source = self::SOURCE_SETTINGS): self
    {
        if (!self::isValidIdentifier($identifier)) {
            throw ConfigurationException::invalid(\sprintf('The provider identifier "%s" must consist of lower-case letters, digits, "-" and "_".', esc_html($identifier)));
        }

        $type = ProviderType::tryFrom(\is_string($config['type'] ?? null) ? $config['type'] : ProviderType::Generic->value)
            ?? throw ConfigurationException::invalid(\sprintf('The provider "%s" has an unknown type; use one of: %s.', esc_html($identifier), esc_html(implode(', ', array_column(ProviderType::cases(), 'value')))));

        $provisioning = $config['provisioning'] ?? [];
        if (!\is_array($provisioning)) {
            throw ConfigurationException::invalid(\sprintf('"provisioning" of the provider "%s" must be an object.', esc_html($identifier)));
        }
        foreach (['enabled', 'login_form', 'logout_at_provider'] as $flag) {
            if (isset($config[$flag]) && !\is_bool($config[$flag])) {
                throw ConfigurationException::invalid(\sprintf('"%s" of the provider "%s" must be true or false.', esc_html($flag), esc_html($identifier)));
            }
        }

        $title = \is_string($config['title'] ?? null) && $config['title'] !== '' ? $config['title'] : $identifier;
        $protocol = array_diff_key($config, array_flip(self::WORDPRESS_KEYS));
        unset($protocol['redirect_uris']);

        /** @var array<string, mixed> $provisioning */
        /** @var array<string, mixed> $protocol */
        $provider = new self(
            $identifier,
            $title,
            $source,
            $type,
            ($config['enabled'] ?? true) !== false,
            \is_string($config['button_label'] ?? null) && $config['button_label'] !== '' ? $config['button_label'] : $title,
            ($config['login_form'] ?? true) !== false,
            ($config['logout_at_provider'] ?? true) !== false,
            ProvisioningOptions::fromArray($provisioning),
            $protocol,
        );
        $provider->relyingPartyConfiguration(); // validates the protocol configuration early

        return $provider;
    }

    public static function isValidIdentifier(string $identifier): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $identifier) === 1;
    }

    public function isReadOnly(): bool
    {
        return $this->source === self::SOURCE_CODE;
    }

    /**
     * The protocol configuration for the redirect URI of this site.
     *
     * @param RequestObjectPublisher|null $publisher where request objects are published if they are passed by reference
     *
     * @throws ConfigurationException
     * @throws ProfileViolationException
     */
    public function relyingPartyConfiguration(?string $redirectUri = null, ?string $postLogoutRedirectUri = null, ?RequestObjectPublisher $publisher = null): RelyingPartyConfiguration
    {
        // Mappings referring to claims of the access token ("access_token:roles") need them read.
        $config = ClaimSet::enableAccessTokenClaims($this->protocol, $this->provisioning->claimReferences());
        if ($redirectUri !== null) {
            $config['redirect_uris'] = [$redirectUri];
        }
        if ($postLogoutRedirectUri !== null) {
            $options = \is_array($config['openid_connect'] ?? null) ? $config['openid_connect'] : [];
            $options['post_logout_redirect_uris'] = [$postLogoutRedirectUri];
            $config['openid_connect'] = $options;
        }

        return RelyingPartyConfiguration::fromArray('oidcauthentication-' . $this->identifier, $config, extensions: self::extensions($publisher));
    }

    /**
     * Whether request objects are passed by reference ({"extensions": {"jar": {"by_reference": true}}}), so the
     * provider fetches them from WordPress.
     */
    public function passesRequestObjectsByReference(): bool
    {
        $extensions = \is_array($this->protocol['extensions'] ?? null) ? $this->protocol['extensions'] : [];

        return \is_array($extensions['jar'] ?? null) && ($extensions['jar']['by_reference'] ?? false) === true;
    }

    public function issuer(): string
    {
        return \is_string($this->protocol['issuer'] ?? null) ? $this->protocol['issuer'] : $this->relyingPartyConfiguration()->client->issuer;
    }

    /**
     * The complete configuration, as stored on the settings page.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type->value,
            'enabled' => $this->enabled,
            'button_label' => $this->buttonLabel,
            'login_form' => $this->showOnLoginForm,
            'logout_at_provider' => $this->logoutAtProvider,
            'provisioning' => $this->provisioning->toArray(),
        ] + $this->protocol;
    }

    /**
     * The built-in extensions, plus request objects by reference served by WordPress and mutual TLS with WordPress'
     * HTTP API.
     */
    private static function extensions(?RequestObjectPublisher $publisher): ExtensionRegistry
    {
        $registry = new ExtensionRegistry();
        $registry->register(Jar::KEY, static function (array $options) use ($publisher): Jar {
            $byReference = ($options['by_reference'] ?? false) === true;
            unset($options['by_reference']);
            $jar = Jar::fromArray($options);

            return $byReference && $publisher !== null ? Jar::byReference($publisher, $jar->key, $jar->algorithm) : $jar;
        });
        $registry->register(Mtls::KEY, static fn(array $options): Mtls => Mtls::withClient(WordPressHttpClient::withClientCertificate($options)));

        return $registry;
    }
}
