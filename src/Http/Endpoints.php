<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Http;

use Sritterkh\WordPressOidcAuthentication\Configuration\Provider;

\defined('ABSPATH') || exit;

/**
 * The URLs of the plugin's endpoints. They are actions of wp-login.php ("wp-login.php?action=oidcauthentication-
 * callback&provider=company"), which works with every permalink setting, keeps the login URL that security plugins may
 * change, and needs no rewrite rules.
 */
final class Endpoints
{
    public const ACTION_PREFIX = 'oidcauthentication-';

    public const LOGIN = 'login';
    public const CALLBACK = 'callback';
    public const INITIATE = 'initiate';
    public const LOGGED_OUT = 'logged-out';
    public const BACK_CHANNEL_LOGOUT = 'backchannel-logout';
    public const FRONT_CHANNEL_LOGOUT = 'frontchannel-logout';
    public const REQUEST_OBJECT = 'request-object';

    public const ALL = [self::LOGIN, self::CALLBACK, self::INITIATE, self::LOGGED_OUT, self::BACK_CHANNEL_LOGOUT, self::FRONT_CHANNEL_LOGOUT, self::REQUEST_OBJECT];

    /**
     * @param array<string, string> $parameters additional query parameters
     */
    public function url(Provider $provider, string $endpoint, array $parameters = []): string
    {
        return add_query_arg(
            array_map(rawurlencode(...), ['action' => self::ACTION_PREFIX . $endpoint, 'provider' => $provider->identifier] + $parameters),
            site_url('wp-login.php', 'login'),
        );
    }

    /**
     * The redirect URI to register at the provider.
     */
    public function redirectUri(Provider $provider): string
    {
        return $this->url($provider, self::CALLBACK);
    }

    /**
     * The prefix of the request URIs of request objects passed by reference ("request_uris" in the registration).
     */
    public function requestObjectBaseUrl(Provider $provider): string
    {
        return $this->url($provider, self::REQUEST_OBJECT) . '&id=';
    }

    /**
     * The start of a login, e.g. for buttons.
     *
     * @param string|null $redirectTo where to go after the login
     */
    public function loginUrl(Provider $provider, ?string $redirectTo = null): string
    {
        return $this->url($provider, self::LOGIN, $redirectTo !== null && $redirectTo !== '' ? ['redirect_to' => $redirectTo] : []);
    }

    /**
     * All URLs to register at the provider, by registration metadata name.
     *
     * @return array<string, string>
     */
    public function registration(Provider $provider): array
    {
        $urls = [
            'redirect_uris' => $this->redirectUri($provider),
            'post_logout_redirect_uris' => $this->url($provider, self::LOGGED_OUT),
            'backchannel_logout_uri' => $this->url($provider, self::BACK_CHANNEL_LOGOUT),
            'frontchannel_logout_uri' => $this->url($provider, self::FRONT_CHANNEL_LOGOUT),
            'initiate_login_uri' => $this->url($provider, self::INITIATE),
        ];
        if ($provider->passesRequestObjectsByReference()) {
            $urls['request_uris'] = $this->requestObjectBaseUrl($provider);
        }

        return $urls;
    }
}
