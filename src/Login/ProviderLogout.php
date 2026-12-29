<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Login;

use Closure;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OpenIdConnect\Logout\LogoutRequest;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Environment\RelyingPartyFactory;
use Sritterkh\WordPressOidcAuthentication\Http\EndpointController;
use Sritterkh\WordPressOidcAuthentication\Http\Endpoints;
use Sritterkh\WordPressOidcAuthentication\Http\LogoutCookie;
use Sritterkh\WordPressOidcAuthentication\Session\SessionStore;

\defined('ABSPATH') || exit;

/**
 * RP-initiated logout (OpenID Connect RP-Initiated Logout 1.0): when a user who signed in with a provider logs out
 * of WordPress, the session at the provider is ended as well, if the provider supports it and the provider setting
 * "logout_at_provider" is on.
 */
final class ProviderLogout
{
    /**
     * @param Closure(): ProviderRepository $providers
     */
    public function __construct(
        private readonly Closure $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly Endpoints $endpoints,
        private readonly SessionStore $sessions,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * For "wp-login.php?action=logout" with a valid nonce: ends the WordPress session and returns the redirect to
     * the provider. Null if WordPress logs out as usual.
     */
    public function start(ServerRequestInterface $request): ?ResponseInterface
    {
        $query = $request->getQueryParams();
        $nonce = $query['_wpnonce'] ?? null;
        if (!\is_string($nonce) || wp_verify_nonce($nonce, 'log-out') === false) {
            return null;
        }
        $state = $this->sessions->current();
        $provider = $state !== null ? ($this->providers)()->find($state->provider) : null;
        if ($state === null || $provider === null || !$provider->enabled || !$provider->logoutAtProvider || $state->issuer !== $provider->issuer()) {
            return null;
        }

        $postLogoutUri = $this->endpoints->url($provider, Endpoints::LOGGED_OUT);
        try {
            $logout = $this->relyingParties->create($provider)->logout();
            if (!$logout->isSupported()) {
                return null;
            }
            $redirect = $logout->start(new LogoutRequest($state->idToken, $postLogoutUri));
        } catch (OAuthException $exception) {
            $this->logger->warning('The logout at provider "{provider}" cannot be started: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return null;
        }

        $user = wp_get_current_user();
        $requested = \is_string($query['redirect_to'] ?? null) && $query['redirect_to'] !== '' ? wp_validate_redirect($query['redirect_to'], '') : '';
        wp_logout();

        $target = $requested !== '' ? $requested : add_query_arg('loggedout', 'true', wp_login_url());
        /** This filter is documented in wp-login.php */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core filter, as wp-login.php applies it
        $target = apply_filters('logout_redirect', $target, $requested, $user);
        $target = wp_validate_redirect(\is_string($target) ? $target : '', wp_login_url());

        $response = EndpointController::redirect($redirect->url);

        return $redirect->state === null ? $response : LogoutCookie::set($response, $redirect->state, $target, $this->clock->now()->getTimestamp(), is_ssl());
    }
}
