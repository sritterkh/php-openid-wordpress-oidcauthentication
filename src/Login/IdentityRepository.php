<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

\defined('ABSPATH') || exit;

/**
 * Links provider identities (issuer + subject) to WordPress users, in user meta.
 *
 * "_oidcauthentication_identity" holds a hash of issuer and subject for the lookup (one row per identity), and
 * "_oidcauthentication_identity_<hash>" the details shown in the user profile.
 */
final class IdentityRepository
{
    public const LOOKUP_KEY = '_oidcauthentication_identity';
    public const DETAILS_PREFIX = '_oidcauthentication_identity_';

    public function findUserId(string $issuer, string $subject): ?int
    {
        $users = get_users([
            'meta_key' => self::LOOKUP_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_value' => self::hash($issuer, $subject), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'fields' => 'ID',
            'number' => 2,
            'blog_id' => 0,
        ]);

        return \count($users) === 1 ? (int) $users[0] : null;
    }

    public function link(int $userId, string $provider, string $issuer, string $subject, int $now): void
    {
        $hash = self::hash($issuer, $subject);
        if (!\in_array($hash, self::lookupValues($userId), true)) {
            add_user_meta($userId, self::LOOKUP_KEY, $hash);
        }
        update_user_meta($userId, self::DETAILS_PREFIX . $hash, ['provider' => $provider, 'iss' => $issuer, 'sub' => $subject, 'linked_at' => $now, 'last_login' => $now]);
    }

    public function touch(int $userId, string $issuer, string $subject, int $now): void
    {
        $key = self::DETAILS_PREFIX . self::hash($issuer, $subject);
        $details = get_user_meta($userId, $key, true);
        if (\is_array($details)) {
            update_user_meta($userId, $key, ['last_login' => $now] + $details);
        }
    }

    public function unlink(int $userId, string $hash): void
    {
        if ($userId < 1) {
            return;
        }
        delete_user_meta($userId, self::LOOKUP_KEY, $hash);
        delete_user_meta($userId, self::DETAILS_PREFIX . $hash);
    }

    /**
     * @return array<string, array{provider: string, iss: string, sub: string, linked_at: int, last_login: int}> hash => details
     */
    public function identitiesOf(int $userId): array
    {
        $identities = [];
        foreach (self::lookupValues($userId) as $hash) {
            $details = \is_string($hash) ? get_user_meta($userId, self::DETAILS_PREFIX . $hash, true) : null;
            if (\is_string($hash) && \is_array($details) && \is_string($details['provider'] ?? null) && \is_string($details['iss'] ?? null) && \is_string($details['sub'] ?? null)) {
                $identities[$hash] = [
                    'provider' => $details['provider'],
                    'iss' => $details['iss'],
                    'sub' => $details['sub'],
                    'linked_at' => \is_int($details['linked_at'] ?? null) ? $details['linked_at'] : 0,
                    'last_login' => \is_int($details['last_login'] ?? null) ? $details['last_login'] : 0,
                ];
            }
        }

        return $identities;
    }

    public function isLinked(int $userId): bool
    {
        return self::lookupValues($userId) !== [];
    }

    /**
     * @return list<mixed>
     */
    private static function lookupValues(int $userId): array
    {
        $values = get_user_meta($userId, self::LOOKUP_KEY);

        return \is_array($values) ? $values : [];
    }

    public static function hash(string $issuer, string $subject): string
    {
        return hash('sha256', $issuer . "\n" . $subject);
    }
}
