<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;

\defined('ABSPATH') || exit;

/**
 * PSR-16 adapter for WordPress transients (stored in the options table or in the persistent object cache).
 *
 * Keys are hashed and contain a generation number, so {@see clear()} invalidates all entries at once. Entries
 * without lifetime expire after a day, as transients without expiration would be autoloaded on every request.
 */
final class TransientCache implements CacheInterface
{
    public const GENERATION_OPTION = 'oidcauthentication_cache_generation';
    private const DEFAULT_LIFETIME = 86400;

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = get_transient($this->transient($key));

        return \is_array($entry) && \array_key_exists('value', $entry) ? $entry['value'] : $default;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $lifetime = self::lifetime($ttl);
        if ($lifetime <= 0) {
            return $this->delete($key);
        }

        return set_transient($this->transient($key), ['value' => $value], $lifetime);
    }

    public function delete(string $key): bool
    {
        delete_transient($this->transient($key));

        return true;
    }

    public function clear(): bool
    {
        update_option(self::GENERATION_OPTION, $this->generation() + 1, false);

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    /**
     * @param iterable<mixed, mixed> $values
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        $success = true;
        foreach ($values as $key => $value) {
            $success = $this->set(\is_string($key) ? $key : (string) json_encode($key), $value, $ttl) && $success;
        }

        return $success;
    }

    /**
     * @param iterable<string> $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return \is_array(get_transient($this->transient($key)));
    }

    private function transient(string $key): string
    {
        // At most 172 characters are allowed; this is 57.
        return 'oidcauthentication_' . substr(hash('sha256', $this->generation() . "\n" . $key), 0, 38);
    }

    private function generation(): int
    {
        $generation = get_option(self::GENERATION_OPTION, 0);

        return is_numeric($generation) ? (int) $generation : 0;
    }

    private static function lifetime(DateInterval|int|null $ttl): int
    {
        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable();

            return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
        }

        return $ttl ?? self::DEFAULT_LIFETIME;
    }
}
