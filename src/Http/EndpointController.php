<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Closure;
use Nyholm\Psr7\Response;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\ErrorCode;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Jar\CacheRequestObjectPublisher;
use Sritterkh\OpenIdConnect\Exception\InvalidLogoutTokenException;
use Sritterkh\OpenIdConnect\Logout\FrontChannelLogout;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Environment\RelyingPartyFactory;
use Sritterkh\WordPressOidcAuthentication\Environment\SecretEncryption;
use Sritterkh\WordPressOidcAuthentication\Login\ProvisioningException;
use Sritterkh\WordPressOidcAuthentication\Login\SignOn;
use Sritterkh\WordPressOidcAuthentication\Session\RevocationList;

\defined('ABSPATH') || exit;

/**
 * The endpoints of {@see Endpoints}: start of the login, callback, third-party initiated login, return from the
 * logout at the provider, back- and front-channel logout, and request objects passed by reference.
 *
 * Every method returns a PSR-7 response; the plugin sends it from wp-login.php.
 */
final class EndpointController
{
    public const ERROR_PARAMETER = 'oidcauthentication_error';

    /**
     * @param Closure(): ProviderRepository $providers
     */
    public function __construct(
        private readonly Closure $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly Endpoints $endpoints,
        private readonly SignOn $signOn,
        private readonly RevocationList $revocations,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(string $endpoint, ServerRequestInterface $request): ResponseInterface
    {
        $identifier = $request->getQueryParams()['provider'] ?? null;
        $provider = \is_string($identifier) ? ($this->providers)()->find($identifier) : null;
        if ($provider === null || !$provider->enabled || !\in_array($endpoint, Endpoints::ALL, true)) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], 'The login provider is not available.');
        }

        return match ($endpoint) {
            Endpoints::LOGIN => $this->login($request, $provider),
            Endpoints::CALLBACK => $this->callback($request, $provider),
            Endpoints::INITIATE => $this->initiate($request, $provider),
            Endpoints::LOGGED_OUT => $this->loggedOut($request, $provider),
            Endpoints::BACK_CHANNEL_LOGOUT => $this->backChannelLogout($request, $provider),
            Endpoints::FRONT_CHANNEL_LOGOUT => $this->frontChannelLogout($request, $provider),
            default => $this->requestObject($request, $provider),
        };
    }

    private function login(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        $query = $request->getQueryParams();
        $authenticationRequest = new AuthenticationRequest();
        if (($query['register'] ?? null) === '1') {
            $authenticationRequest = $authenticationRequest->forRegistration();
        }

        return $this->start($request, $provider, $authenticationRequest, self::requestedTarget($query['redirect_to'] ?? null));
    }

    /**
     * Third-party initiated login (OpenID Connect Core 1.0, section 4): the provider or another party starts the
     * login; only targets on this site are accepted.
     */
    private function initiate(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        try {
            $login = $this->relyingParties->create($provider)->initiateLogin($request, array_values(array_unique([trailingslashit(home_url()), trailingslashit(site_url())])));
        } catch (OAuthException $exception) {
            return self::redirect(self::errorUrl($exception->errorCode()->value));
        }

        return $this->start($request, $provider, $login->authenticationRequest(), self::requestedTarget($login->targetLinkUri));
    }

    private function start(ServerRequestInterface $request, Provider $provider, AuthenticationRequest $authenticationRequest, string $redirectTo): ResponseInterface
    {
        try {
            $redirect = $this->relyingParties->create($provider)->authorize($authenticationRequest);
        } catch (OAuthException $exception) {
            $this->logger->error('Starting the login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'exception' => $exception]);

            return self::redirect(self::errorUrl($exception->errorCode()->value, $redirectTo));
        }

        $store = $this->store($request);
        $store->savePending($redirect->transaction, new PendingLogin($redirectTo));

        return $store->applyTo(self::redirect($redirect->url), is_ssl());
    }

    private function callback(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        $store = $this->store($request);

        return $store->applyTo($this->completeLogin($request, $provider, $store), is_ssl());
    }

    private function completeLogin(ServerRequestInterface $request, Provider $provider, CookieTransactionStore $store): ResponseInterface
    {
        $parameters = $request->getMethod() === 'POST' && \is_array($request->getParsedBody()) ? $request->getParsedBody() : $request->getQueryParams();
        $state = \is_string($parameters['state'] ?? null) ? $parameters['state'] : null;

        try {
            $result = $this->relyingParties->create($provider)->handleCallback($request, $store);
        } catch (OAuthException $exception) {
            $this->logger->warning('Login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'code' => $exception->errorCode()->value]);

            return self::redirect(self::errorUrl($exception->errorCode()->value, ($state !== null ? $store->pendingOf($state) : null)->redirectTo ?? ''));
        }

        $pending = ($state !== null ? $store->pendingOf($state) : null) ?? new PendingLogin();
        if ($result->transaction?->redirectUri !== $this->endpoints->redirectUri($provider)) {
            return self::redirect(self::errorUrl(ErrorCode::InvalidResponse->value, $pending->redirectTo));
        }

        try {
            $user = $this->signOn->signOn($provider, $result);
        } catch (ProvisioningException $exception) {
            $this->logger->notice('Login with provider "{provider}" refused: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return self::redirect(self::errorUrl($exception->reason, $pending->redirectTo));
        }

        return self::redirect(SignOn::redirectTarget($user, $pending->redirectTo));
    }

    /**
     * The user returns from RP-initiated logout at the provider: check the state, go to the remembered target.
     */
    private function loggedOut(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        $pending = LogoutCookie::read($request, $this->clock->now()->getTimestamp());
        $target = add_query_arg('loggedout', 'true', wp_login_url());
        if ($pending !== null) {
            try {
                $this->relyingParties->create($provider)->logout()->verifyReturn($request, $pending['state']);
                $target = $pending['return_url'];
            } catch (OAuthException) {
                $this->logger->notice('Return from the logout at provider "{provider}" with an unknown state.', ['provider' => $provider->identifier]);
            }
        }

        return LogoutCookie::clear(self::redirect($target), is_ssl());
    }

    /**
     * OpenID Connect Back-Channel Logout 1.0, section 2.8: 200 on success, 400 for invalid tokens.
     */
    private function backChannelLogout(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        try {
            $token = $this->relyingParties->create($provider)->backChannelLogout()->handle($request);
        } catch (InvalidLogoutTokenException $exception) {
            $this->logger->warning('Rejected a back-channel logout of provider "{provider}": {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new Response(400, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'], '{"error":"invalid_request","error_description":"The logout token is invalid."}');
        } catch (OAuthException $exception) {
            // e.g. the provider's keys cannot be loaded: the provider may retry
            $this->logger->error('Back-channel logout of provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new Response(503, ['Cache-Control' => 'no-store']);
        }

        // WordPress' own time, as for the login time of its sessions
        $this->revocations->revoke($token->issuer, $token->subject, $token->sessionId, time());
        $this->logger->info('Back-channel logout of provider "{provider}".', ['provider' => $provider->identifier]);

        return new Response(200, ['Cache-Control' => 'no-store']);
    }

    /**
     * OpenID Connect Front-Channel Logout 1.0: only sessions bound to the named provider session are ended.
     */
    private function frontChannelLogout(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        try {
            $logout = $this->relyingParties->create($provider)->frontChannelLogout()->handle($request);
        } catch (InvalidLogoutTokenException|OAuthException $exception) {
            $this->logger->warning('Rejected a front-channel logout of provider "{provider}": {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new Response(400, ['Content-Type' => 'text/html; charset=utf-8'] + FrontChannelLogout::RESPONSE_HEADERS);
        }

        $this->revocations->revoke($logout['issuer'], null, $logout['sessionId'], time());

        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'] + FrontChannelLogout::RESPONSE_HEADERS, '<!DOCTYPE html><title>Logout</title>');
    }

    /**
     * Request objects passed by reference (RFC 9101, section 5.2), fetched by the provider.
     */
    private function requestObject(ServerRequestInterface $request, Provider $provider): ResponseInterface
    {
        $id = $request->getQueryParams()['id'] ?? null;
        $requestObject = \is_string($id) ? $this->relyingParties->requestObjects($provider)->find($id) : null;
        if ($requestObject === null) {
            return new Response(404, ['Cache-Control' => 'no-store']);
        }

        return new Response(200, ['Content-Type' => CacheRequestObjectPublisher::CONTENT_TYPE, 'Cache-Control' => 'no-store'], $requestObject);
    }

    private function store(ServerRequestInterface $request): CookieTransactionStore
    {
        return CookieTransactionStore::fromRequest($request, SecretEncryption::forTransactions(), $this->clock->now()->getTimestamp());
    }

    /**
     * Only targets on this site are kept (filter "allowed_redirect_hosts" of WordPress).
     */
    private static function requestedTarget(mixed $redirectTo): string
    {
        return \is_string($redirectTo) && $redirectTo !== '' ? wp_validate_redirect($redirectTo, '') : '';
    }

    /**
     * The login page with an error code (shown by {@see \Sritterkh\WordPressOidcAuthentication\Login\LoginForm}).
     */
    public static function errorUrl(string $error, string $redirectTo = ''): string
    {
        return add_query_arg(self::ERROR_PARAMETER, rawurlencode($error), wp_login_url($redirectTo));
    }

    public static function redirect(string $url): ResponseInterface
    {
        return new Response(303, ['Location' => $url, 'Cache-Control' => 'no-store']);
    }
}
