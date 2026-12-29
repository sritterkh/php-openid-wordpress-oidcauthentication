<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Session;

use WP_Session_Tokens;

\defined('ABSPATH') || exit;

/**
 * Reads the {@see SessionState} of WordPress sessions. It is attached to the session when it is created (filter
 * "attach_session_information"), so it works with every session token manager.
 */
final class SessionStore
{
    /**
     * Attaches the state to the session WordPress creates while the callback runs (e.g. in wp_set_auth_cookie()).
     *
     * @template T
     *
     * @param callable(): T $createSession
     *
     * @return T
     */
    public function attachWhile(int $userId, SessionState $state, callable $createSession): mixed
    {
        $attach = static fn(array $session, int $sessionUser): array => $sessionUser === $userId ? [SessionState::KEY => $state->toArray()] + $session : $session;
        add_filter('attach_session_information', $attach, 10, 2);
        try {
            return $createSession();
        } finally {
            remove_filter('attach_session_information', $attach, 10);
        }
    }

    public function current(): ?SessionState
    {
        $userId = get_current_user_id();
        $token = wp_get_session_token();

        return $userId > 0 && $token !== '' ? $this->of($userId, $token) : null;
    }

    public function of(int $userId, string $token): ?SessionState
    {
        $session = WP_Session_Tokens::get_instance($userId)->get($token);

        return \is_array($session) ? SessionState::fromArray($session[SessionState::KEY] ?? null) : null;
    }

    /**
     * When the session was created (its "login" time).
     */
    public function loginTime(int $userId, string $token): ?int
    {
        $session = WP_Session_Tokens::get_instance($userId)->get($token);

        return \is_array($session) && \is_int($session['login'] ?? null) ? $session['login'] : null;
    }

    public function destroy(int $userId, string $token): void
    {
        WP_Session_Tokens::get_instance($userId)->destroy($token);
    }
}
