<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Admin;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\WordPressChevalierSso\Configuration\PasswordLogin;
use Sritterkh\WordPressChevalierSso\Configuration\PluginSettings;
use Sritterkh\WordPressChevalierSso\Configuration\Provider;
use Sritterkh\WordPressChevalierSso\Configuration\ProviderRepository;
use Sritterkh\WordPressChevalierSso\Configuration\ProviderType;
use Sritterkh\WordPressChevalierSso\Environment\SecretEncryption;
use Sritterkh\WordPressChevalierSso\Plugin;

\defined('ABSPATH') || exit;

/**
 * The page Settings › OpenID Connect: providers (list, presets, form, connection test and assessment) and the
 * password login policy. Changes are posted to admin-post.php with a nonce and require "manage_options".
 */
final class SettingsPage
{
    public const SLUG = 'chevalier-sso';
    public const CAPABILITY = 'manage_options';

    private const FORM_TRANSIENT = 'chevalier_sso_form_';

    private string $hook = '';

    public function __construct(private readonly Plugin $plugin) {}

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            $hook = add_options_page(__('OpenID Connect', 'chevalier-sso'), __('OpenID Connect', 'chevalier-sso'), self::CAPABILITY, self::SLUG, $this->render(...));
            $this->hook = \is_string($hook) ? $hook : '';
        });
        add_action('admin_enqueue_scripts', function (string $hook): void {
            if ($hook === $this->hook && $this->hook !== '') {
                wp_enqueue_style('chevalier-sso-admin', $this->plugin->assetsUrl() . 'admin.css', [], Plugin::VERSION);
                wp_enqueue_script('chevalier-sso-admin', $this->plugin->assetsUrl() . 'admin.js', [], Plugin::VERSION, ['in_footer' => true]);
            }
        });
        add_action('admin_post_chevalier_sso_save_provider', $this->saveProvider(...));
        add_action('admin_post_chevalier_sso_delete_provider', $this->deleteProvider(...));
        add_action('admin_post_chevalier_sso_save_settings', $this->saveSettings(...));
        add_filter('plugin_action_links_' . plugin_basename($this->plugin->file), fn(array $links): array => [
            '<a href="' . esc_url(self::url()) . '">' . esc_html__('Settings', 'chevalier-sso') . '</a>',
            ...$links,
        ]);
    }

    /**
     * @param array<string, string> $parameters
     */
    public static function url(array $parameters = []): string
    {
        return add_query_arg(\array_map(rawurlencode(...), ['page' => self::SLUG] + $parameters), admin_url('options-general.php'));
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to manage the login providers.', 'chevalier-sso'), 403);
        }
        $view = self::query('view');
        $identifier = self::query('provider');
        $providers = $this->plugin->providers();

        // Values and error of a failed save, shown once.
        $failed = get_transient(self::FORM_TRANSIENT . get_current_user_id());
        delete_transient(self::FORM_TRANSIENT . get_current_user_id());
        $failed = \is_array($failed) ? $failed : [];

        $variables = ['notice' => self::query('notice'), 'error' => \is_string($failed['error'] ?? null) ? $failed['error'] : null, 'assetsUrl' => $this->plugin->assetsUrl()];
        match (true) {
            $view === 'new' => $this->view('new', $variables + ['presets' => ProviderPresets::all()]),
            $view === 'edit' => $this->renderForm($identifier, self::query('type'), $variables, \is_array($failed['values'] ?? null) ? $failed['values'] : null),
            $view === 'show' && $providers->find($identifier) !== null => $this->renderShow($providers->find($identifier), $variables),
            default => $this->view('list', $variables + [
                'providers' => $providers->all(),
                'errors' => $providers->errors(),
                'settings' => $this->plugin->settings(),
                'roles' => wp_roles()->get_names(),
            ]),
        };
    }

    /**
     * Saves a provider of the settings page; invalid configurations are shown again with the error.
     */
    public function saveProvider(): void
    {
        check_admin_referer('chevalier_sso_save_provider');
        $this->authorize();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by Provider::fromArray()
        $input = isset($_POST['provider']) && \is_array($_POST['provider']) ? wp_unslash($_POST['provider']) : [];
        $input = \is_array($input) ? $input : [];
        $original = isset($_POST['original']) && \is_string($_POST['original']) ? sanitize_key(wp_unslash($_POST['original'])) : '';
        $identifier = $original !== '' ? $original : (\is_string($input['identifier'] ?? null) ? strtolower(trim($input['identifier'])) : '');

        $stored = self::storedProviders();
        if ($original === '' && (isset($stored[$identifier]) || $this->plugin->providers()->find($identifier) !== null)) {
            $this->fail($input, __('A provider with this identifier exists already.', 'chevalier-sso'), $identifier);
        }
        $existing = \is_array($stored[$identifier] ?? null) ? $stored[$identifier] : [];
        $encryption = new SecretEncryption();
        $config = ProviderForm::toConfig($input, $existing, static fn(string $secret): string => $encryption->encrypt($secret));

        try {
            Provider::fromArray($identifier, $config);
        } catch (OAuthException $exception) {
            $this->fail($input, $exception->getMessage(), $original);
        }

        $stored[$identifier] = $config;
        update_option(ProviderRepository::OPTION, $stored, false);
        $this->redirect(self::url(['view' => 'show', 'provider' => $identifier, 'notice' => 'saved']));
    }

    public function deleteProvider(): void
    {
        check_admin_referer('chevalier_sso_delete_provider');
        $this->authorize();
        $identifier = isset($_POST['provider']) && \is_string($_POST['provider']) ? sanitize_key(wp_unslash($_POST['provider'])) : '';
        $stored = self::storedProviders();
        unset($stored[$identifier]);
        update_option(ProviderRepository::OPTION, $stored, false);
        $this->redirect(self::url(['notice' => 'deleted']));
    }

    public function saveSettings(): void
    {
        check_admin_referer('chevalier_sso_save_settings');
        $this->authorize();
        $mode = isset($_POST['password_login']) && \is_string($_POST['password_login']) ? sanitize_key(wp_unslash($_POST['password_login'])) : '';
        $roles = isset($_POST['password_login_roles']) && \is_array($_POST['password_login_roles']) ? \array_map('sanitize_key', wp_unslash($_POST['password_login_roles'])) : [];
        $settings = new PluginSettings(PasswordLogin::tryFrom($mode) ?? PasswordLogin::Allowed, array_values(array_intersect($roles, array_keys(wp_roles()->get_names()))));
        update_option(PluginSettings::OPTION, $settings->toArray(), false);
        $this->redirect(self::url(['notice' => 'settings']));
    }

    /**
     * @param array<string, mixed>      $variables
     * @param array<array-key, mixed>|null $values the submitted values of a failed save
     */
    private function renderForm(string $identifier, string $type, array $variables, ?array $values): void
    {
        $provider = $this->plugin->providers()->find($identifier);
        if ($provider?->isReadOnly() === true) {
            $this->renderShow($provider, $variables);

            return;
        }
        $stored = self::storedProviders();
        if ($values === null && \is_array($stored[$identifier] ?? null)) {
            $values = ProviderForm::toInput($stored[$identifier]);
        }
        if ($values === null) {
            $preset = ProviderPresets::get($type) ?? ProviderPresets::get('generic');
            $values = ProviderForm::toInput([
                'type' => $preset['type']->value ?? 'generic',
                'title' => ($preset['type'] ?? ProviderType::Generic)->label(),
                'button_label' => $preset['button_label'] ?? '',
                'issuer' => $preset['issuer'] ?? '',
                'scopes' => ['profile', 'email'],
            ]) + ['identifier' => $preset['identifier'] ?? ''];
        }

        $this->view('form', $variables + [
            'identifier' => isset($stored[$identifier]) ? $identifier : '',
            'values' => $values,
            'preset' => ProviderPresets::get(\is_string($values['type'] ?? null) ? $values['type'] : 'generic'),
            'roles' => wp_roles()->get_names(),
        ]);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderShow(Provider $provider, array $variables): void
    {
        $this->view('show', $variables + [
            'provider' => $provider,
            'urls' => $this->plugin->endpoints()->registration($provider),
            'assessment' => new Assessment($this->plugin->relyingParties())->assess($provider),
        ]);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function view(string $name, array $variables): void
    {
        $file = \dirname($this->plugin->file) . '/templates/admin/' . $name . '.php';
        (static function (string $file, array $variables): void {
            // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- template variables
            extract($variables, \EXTR_SKIP);
            require $file;
        })($file, $variables);
    }

    private function authorize(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to manage the login providers.', 'chevalier-sso'), 403);
        }
    }

    /**
     * @param array<array-key, mixed> $input
     */
    private function fail(array $input, string $message, string $identifier): never
    {
        $userId = get_current_user_id();
        // Secrets and key material are never kept for the form; references (files, environment) are not secret.
        unset($input['client_secret'], $input['client_key_passphrase'], $input['tls_key_passphrase']);
        if (!\is_string($input['client_key'] ?? null) || !ProviderForm::isReference(trim($input['client_key']))) {
            unset($input['client_key']);
        }
        set_transient(self::FORM_TRANSIENT . $userId, ['values' => $input, 'error' => $message], 300);
        $this->redirect(self::url(array_filter(['view' => 'edit', 'provider' => $identifier, 'type' => \is_string($input['type'] ?? null) ? $input['type'] : ''], static fn(string $value): bool => $value !== '')));
    }



    private function redirect(string $url): never
    {
        wp_safe_redirect($url, 303);
        exit;
    }

    /**
     * @return array<string, mixed>
     */
    private static function storedProviders(): array
    {
        $stored = get_option(ProviderRepository::OPTION, []);

        return \is_array($stored) ? array_filter($stored, static fn(mixed $config, mixed $identifier): bool => \is_string($identifier) && \is_array($config), \ARRAY_FILTER_USE_BOTH) : [];
    }

    private static function query(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a view only
        return isset($_GET[$name]) && \is_string($_GET[$name]) ? sanitize_key(wp_unslash($_GET[$name])) : '';
    }
}
