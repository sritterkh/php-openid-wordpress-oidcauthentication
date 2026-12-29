<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use Psr\Clock\ClockInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OAuth\Jar\CacheRequestObjectPublisher;
use Sritterkh\OpenIdConnect\RelyingParty;
use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;
use Sritterkh\WordPressOidcAuthentication\Http\Endpoints;

\defined('ABSPATH') || exit;

/**
 * Creates the relying party of a provider with the endpoint URLs of this site.
 */
final class RelyingPartyFactory
{
    /** @var array<string, RelyingParty> */
    private array $relyingParties = [];

    public function __construct(
        private readonly Environment $environment,
        private readonly Endpoints $endpoints,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * @throws OAuthException
     */
    public function create(Provider $provider): RelyingParty
    {
        return $this->relyingParties[$provider->identifier] ??= RelyingParty::create(
            $provider->relyingPartyConfiguration(
                $this->endpoints->redirectUri($provider),
                $this->endpoints->url($provider, Endpoints::LOGGED_OUT),
                $this->requestObjects($provider),
            ),
            $this->environment,
        );
    }

    /**
     * Request objects passed by reference: kept in the cache until they expire and served by the endpoint
     * {@see Endpoints::REQUEST_OBJECT}.
     */
    public function requestObjects(Provider $provider): CacheRequestObjectPublisher
    {
        return new CacheRequestObjectPublisher($this->environment->cache, $this->endpoints->requestObjectBaseUrl($provider), $this->clock);
    }

    public function environment(): Environment
    {
        return $this->environment;
    }
}
