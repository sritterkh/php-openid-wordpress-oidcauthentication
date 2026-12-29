<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Session;

use Psr\Log\LoggerInterface;

\defined('ABSPATH') || exit;

/**
 * Ends WordPress sessions whose provider session was logged out (back- or front-channel logout): the current user
 * is determined as nobody, and the session is destroyed. Works for every kind of request, including the REST API.
 */
final class SessionGuard
{
    public function __construct(
        private readonly SessionStore $sessions,
        private readonly RevocationList $revocations,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Filter "determine_current_user", after the cookie authentication of WordPress.
     */
    public function determineCurrentUser(mixed $userId): mixed
    {
        if (!\is_int($userId) || $userId <= 0) {
            return $userId;
        }
        $token = wp_get_session_token();
        if ($token === '') {
            return $userId;
        }
        $state = $this->sessions->of($userId, $token);
        if ($state === null || !$this->revocations->isRevoked($state, $this->sessions->loginTime($userId, $token) ?? 0)) {
            return $userId;
        }

        $this->sessions->destroy($userId, $token);
        $this->logger->info('Ended a session of user {user} logged out at provider "{provider}".', ['user' => $userId, 'provider' => $state->provider]);

        return false;
    }
}
