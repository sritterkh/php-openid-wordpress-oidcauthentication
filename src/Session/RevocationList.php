<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Session;

\defined('ABSPATH') || exit;

/**
 * Provider sessions ended by back- or front-channel logout. WordPress stores only hashes of session tokens, so the
 * affected sessions cannot be looked up directly; {@see SessionGuard} ends them when they are used next.
 *
 * Entries are hashes of issuer and session ID (sid), or of issuer and subject with the time of the logout (all
 * sessions of the user created until then). They are removed after {@see RETENTION}, the longest lifetime of a
 * WordPress session ("remember me").
 */
final class RevocationList
{
    public const OPTION = 'oidcauthentication_revocations';
    public const RETENTION = 14 * 86400;

    public function revoke(string $issuer, ?string $subject, ?string $sessionId, int $now): void
    {
        $entries = array_filter($this->entries(), static fn(array $entry): bool => $entry[1] > $now);
        if ($sessionId !== null) {
            $entries[self::key('sid', $issuer, $sessionId)] = [$now, $now + self::RETENTION];
        } elseif ($subject !== null) {
            $entries[self::key('sub', $issuer, $subject)] = [$now, $now + self::RETENTION];
        }
        update_option(self::OPTION, $entries, false);
    }

    /**
     * @param int $loginTime when the WordPress session was created
     */
    public function isRevoked(SessionState $state, int $loginTime): bool
    {
        $entries = $this->entries();
        if ($entries === []) {
            return false;
        }
        if ($state->sessionId !== null && isset($entries[self::key('sid', $state->issuer, $state->sessionId)])) {
            return true;
        }
        $subject = $entries[self::key('sub', $state->issuer, $state->subject)] ?? null;

        return $subject !== null && $loginTime <= $subject[0];
    }

    /**
     * @return array<string, array{int, int}> key => [revoked at, expires at]
     */
    private function entries(): array
    {
        $entries = get_option(self::OPTION, []);
        if (!\is_array($entries)) {
            return [];
        }

        $valid = [];
        foreach ($entries as $key => $entry) {
            if (\is_string($key) && \is_array($entry) && \is_int($entry[0] ?? null) && \is_int($entry[1] ?? null)) {
                $valid[$key] = [$entry[0], $entry[1]];
            }
        }

        return $valid;
    }

    private static function key(string $type, string $issuer, string $value): string
    {
        return $type . ':' . hash('sha256', $issuer . "\n" . $value);
    }
}
