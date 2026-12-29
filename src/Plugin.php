<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Log\LoggerInterface;
use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OAuth\Http\SystemClock;
use Sritterkh\WordPressOidcAuthentication\Admin\SettingsPage;
use Sritterkh\WordPressOidcAuthentication\Admin\UserProfile;
use Sritterkh\WordPressOidcAuthentication\Configuration\PluginSettings;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\WordPressOidcAuthentication\Environment\Logger;
use Sritterkh\WordPressOidcAuthentication\Environment\RelyingPartyFactory;
use Sritterkh\WordPressOidcAuthentication\Environment\TransientCache;
use Sritterkh\WordPressOidcAuthentication\Environment\WordPressHttpClient;
use Sritterkh\WordPressOidcAuthentication\Environment\WordPressKeyProvider;
use Sritterkh\WordPressOidcAuthentication\Http\EndpointController;
use Sritterkh\WordPressOidcAuthentication\Http\Endpoints;
use Sritterkh\WordPressOidcAuthentication\Http\ResponseEmitter;
use Sritterkh\WordPressOidcAuthentication\Http\ServerRequestFactory;
use Sritterkh\WordPressOidcAuthentication\Login\IdentityRepository;
use Sritterkh\WordPressOidcAuthentication\Login\LoginForm;
use Sritterkh\WordPressOidcAuthentication\Login\PasswordLoginPolicy;
use Sritterkh\WordPressOidcAuthentication\Login\ProviderLogout;
use Sritterkh\WordPressOidcAuthentication\Login\SignOn;
use Sritterkh\WordPressOidcAuthentication\Login\UserProvisioner;
use Sritterkh\WordPressOidcAuthentication\Session\RevocationList;
use Sritterkh\WordPressOidcAuthentication\Session\SessionGuard;
use Sritterkh\WordPressOidcAuthentication\Session\SessionStore;
use wpdb;

\defined('ABSPATH') || exit;

/**
 * The plugin: registers the hooks and creates the services when they are first needed.
 */
final class Plugin
{
    public const VERSION = '1.0.0-dev';
    public const TEXT_DOMAIN = 'oidcauthentication';

    private static ?self $instance = null;

    private ?ProviderRepository $providers = null;
    private ?PluginSettings $settings = null;
    private ?Environment $environment = null;
    private ?RelyingPartyFactory $relyingParties = null;
    private ?SessionStore $sessions = null;
    private ?IdentityRepository $identities = null;
    private ?PasswordLoginPolicy $passwordLogin = null;
    private ?LoginForm $loginForm = null;

    private function __construct(public readonly string $file) {}

    public static function boot(string $file): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        self::$instance = new self($file);
        self::$instance->registerHooks();

        return self::$instance;
    }

    public static function instance(): self
    {
        return self::$instance ?? throw new LogicException('The plugin has not been booted.');
    }

    private function loadTranslations(string $locale): void
    {
        unload_textdomain(self::TEXT_DOMAIN, true);
        // WordPress prefers the .l10n.php file next to the given .mo file.
        load_textdomain(self::TEXT_DOMAIN, \dirname($this->file) . '/languages/' . self::TEXT_DOMAIN . '-' . $locale . '.mo', $locale);
    }

    private function registerHooks(): void
    {
        // Loaded from the plugin folder by absolute path, so the translations also work when the plugin is installed
        // outside the plugin directory (e.g. with Composer); reloaded when the locale is switched.
        add_action('init', fn() => $this->loadTranslations(determine_locale()));
        add_action('change_locale', fn(string $locale) => $this->loadTranslations($locale));

        foreach (Endpoints::ALL as $endpoint) {
            add_action('login_form_' . Endpoints::ACTION_PREFIX . $endpoint, function () use ($endpoint): void {
                ResponseEmitter::emit(
                    $this->endpointController()->handle($endpoint, ServerRequestFactory::fromGlobals()),
                    // The provider embeds the front-channel logout page in an iframe.
                    $endpoint === Endpoints::FRONT_CHANNEL_LOGOUT ? ['X-Frame-Options'] : [],
                );
            });
        }
        add_action('login_form_logout', function (): void {
            $response = $this->providerLogout()->start(ServerRequestFactory::fromGlobals());
            if ($response !== null) {
                ResponseEmitter::emit($response);
            }
        }, 1);

        add_filter('determine_current_user', fn(mixed $userId): mixed => $this->sessionGuard()->determineCurrentUser($userId), 99);

        add_action('login_form', fn() => $this->loginForm()->renderOnLoginForm());
        add_action('login_enqueue_scripts', fn() => $this->loginForm()->enqueueStyles(self::VERSION));
        add_filter('login_body_class', fn(array $classes): array => $this->loginForm()->bodyClass($classes));
        add_filter('wp_login_errors', fn(mixed $errors): mixed => $this->loginForm()->loginErrors($errors));
        add_shortcode('oidcauthentication_login', fn(array|string $attributes): string => $this->loginForm()->shortcode($attributes));

        add_filter('wp_authenticate_user', fn(mixed $user): mixed => $this->passwordLogin()->authenticate($user), 99);
        add_filter('allow_password_reset', fn(mixed $allow, mixed $userId): mixed => $this->passwordLogin()->allowPasswordReset($allow, $userId), 10, 2);

        foreach ([ProviderRepository::OPTION, PluginSettings::OPTION] as $option) {
            add_action('update_option_' . $option, $this->reset(...));
            add_action('add_option_' . $option, $this->reset(...));
        }

        if (is_admin()) {
            new SettingsPage($this)->register();
            new UserProfile($this)->register();
        }
    }

    /**
     * Forgets the configuration after it was changed.
     */
    public function reset(): void
    {
        $this->providers = null;
        $this->settings = null;
        $this->environment = null;
        $this->relyingParties = null;
    }

    public function providers(): ProviderRepository
    {
        return $this->providers ??= ProviderRepository::fromWordPress();
    }

    public function settings(): PluginSettings
    {
        return $this->settings ??= PluginSettings::fromWordPress();
    }

    /**
     * The services for the OAuth libraries: WordPress' HTTP API, transients, the plugin's key provider and logger.
     */
    public function environment(): Environment
    {
        if ($this->environment !== null) {
            return $this->environment;
        }
        $factory = new Psr17Factory();
        $environment = new Environment(
            WordPressHttpClient::create(),
            $factory,
            $factory,
            new TransientCache(),
            new WebTokenJoseProvider(),
            new SystemClock(),
            new WordPressKeyProvider(),
            new Logger(),
        );

        /**
         * Filters the services used for OpenID Connect, e.g. to use another HTTP client, cache or logger.
         *
         * @param Environment $environment
         */
        $filtered = apply_filters('oidcauthentication_environment', $environment);

        return $this->environment = $filtered instanceof Environment ? $filtered : $environment;
    }

    public function endpoints(): Endpoints
    {
        return new Endpoints();
    }

    public function relyingParties(): RelyingPartyFactory
    {
        return $this->relyingParties ??= new RelyingPartyFactory($this->environment(), $this->endpoints(), $this->environment()->clock);
    }

    public function endpointController(): EndpointController
    {
        return new EndpointController(
            $this->providers(...),
            $this->relyingParties(),
            $this->endpoints(),
            new SignOn(new UserProvisioner($this->identities(), $this->environment()->clock, $this->logger()), $this->sessions(), $this->logger()),
            new RevocationList(),
            $this->environment()->clock,
            $this->logger(),
        );
    }

    public function providerLogout(): ProviderLogout
    {
        return new ProviderLogout($this->providers(...), $this->relyingParties(), $this->endpoints(), $this->sessions(), $this->environment()->clock, $this->logger());
    }

    public function sessions(): SessionStore
    {
        return $this->sessions ??= new SessionStore();
    }

    public function identities(): IdentityRepository
    {
        return $this->identities ??= new IdentityRepository();
    }

    public function passwordLogin(): PasswordLoginPolicy
    {
        return $this->passwordLogin ??= new PasswordLoginPolicy($this->settings(...), $this->identities());
    }

    public function loginForm(): LoginForm
    {
        return $this->loginForm ??= new LoginForm($this->providers(...), $this->endpoints(), $this->passwordLogin(), $this->assetsUrl());
    }

    public function logger(): LoggerInterface
    {
        return $this->environment()->logger;
    }

    public function assetsUrl(): string
    {
        return plugins_url('assets/', $this->file);
    }

    private function sessionGuard(): SessionGuard
    {
        return new SessionGuard($this->sessions(), new RevocationList(), $this->logger());
    }

    /**
     * Removes all data of the plugin (uninstall.php).
     */
    public static function uninstall(): void
    {
        foreach ([ProviderRepository::OPTION, PluginSettings::OPTION, RevocationList::OPTION, TransientCache::GENERATION_OPTION] as $option) {
            delete_option($option);
        }
        delete_metadata('user', 0, IdentityRepository::LOOKUP_KEY, '', true);
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!$wpdb instanceof wpdb) {
            return;
        }
        // Identity details and transients have generated names; there is no API to delete them by prefix.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like(IdentityRepository::DETAILS_PREFIX) . '%') ?? '');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like('_transient_oidcauthentication_') . '%', $wpdb->esc_like('_transient_timeout_oidcauthentication_') . '%') ?? '');
    }
}
