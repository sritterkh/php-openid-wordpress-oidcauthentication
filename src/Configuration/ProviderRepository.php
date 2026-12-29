<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Configuration;

use InvalidArgumentException;
use Sritterkh\OAuth\Exception\OAuthException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

\defined('ABSPATH') || exit;

/**
 * All providers: those maintained on the settings page and those defined in code, which cannot be edited there.
 *
 * Code providers come from the file named by the constant OIDCAUTHENTICATION_CONFIG (YAML, or PHP returning an
 * array) with a "providers" map, and from the filter "oidcauthentication_providers". A code provider replaces a
 * settings provider with the same identifier. Invalid providers are left out and reported by {@see errors()}.
 */
final class ProviderRepository
{
    public const OPTION = 'oidcauthentication_providers';
    public const CONFIG_CONSTANT = 'OIDCAUTHENTICATION_CONFIG';

    /** @var array<string, Provider> */
    private array $providers = [];

    /** @var array<string, string> identifier => error message */
    private array $errors = [];

    /**
     * @param array<array-key, mixed> $settingsProviders identifier => configuration
     * @param array<array-key, mixed> $codeProviders     identifier => configuration
     */
    public function __construct(array $settingsProviders, array $codeProviders)
    {
        foreach ([Provider::SOURCE_SETTINGS => $settingsProviders, Provider::SOURCE_CODE => $codeProviders] as $source => $definitions) {
            foreach ($definitions as $identifier => $config) {
                $identifier = (string) $identifier;
                if (!\is_array($config)) {
                    $this->errors[$identifier] = 'The provider configuration must be an object.';
                    continue;
                }
                try {
                    $this->providers[$identifier] = Provider::fromArray($identifier, $config, $source);
                    unset($this->errors[$identifier]);
                } catch (OAuthException $exception) {
                    unset($this->providers[$identifier]);
                    $this->errors[$identifier] = $exception->getMessage();
                }
            }
        }
    }

    public static function fromWordPress(): self
    {
        $settings = get_option(self::OPTION, []);
        $code = [];
        $errors = [];
        if (\defined(self::CONFIG_CONSTANT)) {
            $file = \constant(self::CONFIG_CONSTANT);
            try {
                $code = \is_string($file) ? self::load($file) : throw new InvalidArgumentException('The constant must name a file.');
            } catch (InvalidArgumentException|ParseException $exception) {
                $errors[self::CONFIG_CONSTANT] = $exception->getMessage();
            }
        }

        /**
         * Filters the providers defined in code (identifier => configuration in the array schema).
         *
         * @param array<array-key, mixed> $code
         */
        $code = apply_filters('oidcauthentication_providers', $code);

        $repository = new self(\is_array($settings) ? $settings : [], \is_array($code) ? $code : []);
        $repository->errors += $errors;

        return $repository;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException
     * @throws ParseException
     */
    public static function load(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new InvalidArgumentException(\sprintf('The provider configuration "%s" cannot be read.', esc_html($file)));
        }
        $data = str_ends_with(strtolower($file), '.php') ? (static fn(): mixed => require $file)() : Yaml::parseFile($file);
        if (!\is_array($data) || !\is_array($data['providers'] ?? [])) {
            throw new InvalidArgumentException(\sprintf('The provider configuration "%s" must contain a "providers" map.', esc_html($file)));
        }

        return $data['providers'] ?? [];
    }

    public function find(string $identifier): ?Provider
    {
        return $this->providers[$identifier] ?? null;
    }

    /**
     * Providers offered for login.
     *
     * @return list<Provider>
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->providers, static fn(Provider $provider): bool => $provider->enabled));
    }

    /**
     * @return array<string, Provider>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string, string> identifier => error message
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
