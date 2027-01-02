<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Tests\Integration;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Sritterkh\WordPressChevalierSso\Admin\Assessment;
use Sritterkh\WordPressChevalierSso\Admin\FindingTexts;
use Sritterkh\WordPressChevalierSso\Admin\ProviderForm;
use Sritterkh\WordPressChevalierSso\Admin\ProviderPresets;
use Sritterkh\WordPressChevalierSso\Admin\SettingsPage;
use Sritterkh\WordPressChevalierSso\Admin\UserProfile;
use Sritterkh\WordPressChevalierSso\Configuration\PasswordLogin;
use Sritterkh\WordPressChevalierSso\Configuration\ProviderRepository;
use Sritterkh\WordPressChevalierSso\Environment\SecretEncryption;
use Sritterkh\WordPressChevalierSso\Plugin;
use WP_User;

#[CoversClass(SettingsPage::class)]
#[CoversClass(ProviderForm::class)]
#[CoversClass(ProviderPresets::class)]
#[CoversClass(Assessment::class)]
#[CoversClass(FindingTexts::class)]
#[CoversClass(UserProfile::class)]
final class AdminTest extends IntegrationTestCase
{
    private SettingsPage $page;

    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        $this->page = new SettingsPage(Plugin::instance());
        add_filter('wp_redirect', static function (string $location): string {
            if ($location !== '') {
                throw new RedirectException($location);
            }

            return $location;
        });
    }

    protected function tearDown(): void
    {
        remove_all_filters('wp_redirect');
        $_POST = [];
        parent::tearDown();
    }

    #[Test]
    public function thePresetsListTheMostCommonProductsFirst(): void
    {
        $_GET = ['page' => SettingsPage::SLUG, 'view' => 'new'];
        $html = $this->render();

        preg_match_all('/data-chevalier-sso-preset="([a-z_0-9]+)"/', $html, $presets);
        self::assertSame(['keycloak', 'entra_id', 'google', 'adfs', 'auth0', 'generic', 'bare_id'], $presets[1]);

        $_GET = ['page' => SettingsPage::SLUG];
        self::assertStringContainsString('No login provider yet', $this->render());
    }

    #[Test]
    public function aNewProviderIsSavedWithAnEncryptedSecret(): void
    {
        $_GET = ['page' => SettingsPage::SLUG, 'view' => 'edit', 'type' => 'keycloak'];
        $form = $this->render();
        self::assertStringContainsString('name="provider[identifier]" value="keycloak"', $form);
        self::assertStringContainsString('data-chevalier-sso-uses="certificate"', $form);

        $location = $this->post('chevalier_sso_save_provider', ['original' => '', 'provider' => self::input(['identifier' => 'company'])]);

        self::assertStringContainsString('view=show', $location);
        self::assertStringContainsString('notice=saved', $location);
        $stored = self::stored('company');
        $secret = self::path($stored, 'client', 'authentication', 'secret');
        self::assertIsString($secret);
        self::assertStringStartsWith(SecretEncryption::PREFIX, $secret);
        self::assertSame(self::CLIENT_SECRET, new SecretEncryption()->decrypt($secret));
        self::assertSame([['claim' => 'groups', 'value' => 'members']], self::path($stored, 'provisioning', 'access', 'rules'));

        // Editing without a new secret keeps the stored one; values of hidden fields are dropped.
        $this->post('chevalier_sso_save_provider', ['original' => 'company', 'provider' => self::input(['client_secret' => '', 'tls_certificate' => '/ignored.crt'])]);
        $stored = self::stored('company');
        self::assertSame($secret, self::path($stored, 'client', 'authentication', 'secret'));
        self::assertArrayNotHasKey('extensions', $stored, 'the certificate is not used by client_secret_basic');
    }

    #[Test]
    public function invalidProvidersAreShownAgainWithTheError(): void
    {
        $location = $this->post('chevalier_sso_save_provider', ['original' => '', 'provider' => self::input(['identifier' => 'company', 'issuer' => 'not a url'])]);
        self::assertStringContainsString('view=edit', $location);
        self::assertFalse(get_option(ProviderRepository::OPTION));

        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        $_GET = \array_map(\strval(...), array_filter($query, \is_string(...)));
        $html = $this->render();
        self::assertStringContainsString('The provider was not saved:', $html);
        self::assertStringContainsString('value="not a url"', $html, 'the submitted values are kept');
        self::assertStringNotContainsString(self::CLIENT_SECRET, $html, 'secrets are never sent back');
    }

    #[Test]
    public function pastedKeysOfInvalidProvidersAreNotKept(): void
    {
        $key = "-----BEGIN PRIVATE KEY-----\nMIIEtest\n-----END PRIVATE KEY-----";
        $this->post('chevalier_sso_save_provider', ['original' => '', 'provider' => self::input(['identifier' => 'company', 'issuer' => 'not a url', 'authentication_method' => 'private_key_jwt', 'client_key' => $key])]);

        $failed = get_transient('chevalier_sso_form_' . get_current_user_id());
        self::assertIsArray($failed);
        self::assertIsArray($failed['values']);
        self::assertArrayNotHasKey('client_key', $failed['values']);

        $this->post('chevalier_sso_save_provider', ['original' => '', 'provider' => self::input(['identifier' => 'company', 'issuer' => 'not a url', 'authentication_method' => 'private_key_jwt', 'client_key' => 'file:///keys/client.pem'])]);
        $failed = get_transient('chevalier_sso_form_' . get_current_user_id());
        self::assertIsArray($failed);
        self::assertIsArray($failed['values']);
        self::assertSame('file:///keys/client.pem', $failed['values']['client_key'], 'references are not secret');
    }

    #[Test]
    public function theDetailPageShowsTheUrlsAndTheAssessment(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $_GET = ['page' => SettingsPage::SLUG, 'view' => 'show', 'provider' => 'company'];

        $html = $this->render();

        self::assertStringContainsString(esc_attr(self::redirectUri('company')), $html);
        self::assertStringContainsString('backchannel_logout_uri', $html);
        self::assertStringContainsString('id="chevalier-sso-grade"', $html);
        self::assertStringContainsString('client_secret_basic', $html);
        self::assertStringContainsString('Authorization requests are pushed to the server', $html, 'findings are shown');
    }

    #[Test]
    public function providersAreDeletedAndSettingsSaved(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);

        self::assertStringContainsString('notice=deleted', $this->post('chevalier_sso_delete_provider', ['provider' => 'company']));
        self::assertSame([], get_option(ProviderRepository::OPTION));

        $this->post('chevalier_sso_save_settings', ['password_login' => 'disabled_for_roles', 'password_login_roles' => ['editor', 'unknown']]);
        Plugin::instance()->reset();
        self::assertSame(PasswordLogin::DisabledForRoles, Plugin::instance()->settings()->passwordLogin);
        self::assertSame(['editor'], Plugin::instance()->settings()->passwordLoginRoles);
    }

    #[Test]
    public function administratorsSeeLinkAndUnlinkIdentities(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $user = new WP_User(self::createUser('bob'));
        $profile = new UserProfile(Plugin::instance());

        $location = $this->post('chevalier_sso_link_identity', ['user_id' => (string) $user->ID, 'chevalier_sso_provider' => 'company', 'chevalier_sso_subject' => 'alice'], 'chevalier_sso_link_identity_' . $user->ID, $profile->link(...));
        self::assertStringContainsString('chevalier_sso_notice=linked', $location);
        self::assertSame($user->ID, Plugin::instance()->identities()->findUserId('https://op.test', 'alice'));

        ob_start();
        $profile->render($user);
        self::assertStringContainsString('<code>alice</code>', (string) ob_get_clean());

        $other = self::createUser('carol');
        $taken = $this->post('chevalier_sso_link_identity', ['user_id' => (string) $other, 'chevalier_sso_provider' => 'company', 'chevalier_sso_subject' => 'alice'], 'chevalier_sso_link_identity_' . $other, $profile->link(...));
        self::assertStringContainsString('chevalier_sso_notice=link_taken', $taken);

        $hash = array_key_first(Plugin::instance()->identities()->identitiesOf($user->ID));
        $this->post('chevalier_sso_unlink_identity', ['user_id' => (string) $user->ID, 'identity' => (string) $hash], 'chevalier_sso_unlink_identity_' . $user->ID, $profile->unlink(...));
        self::assertNull(Plugin::instance()->identities()->findUserId('https://op.test', 'alice'));
    }

    #[Test]
    public function everyTextHasAGermanTranslation(): void
    {
        $root = \dirname(__DIR__, 2);
        $translations = require $root . '/languages/chevalier-sso-de_DE.l10n.php';
        self::assertIsArray($translations);
        $messages = $translations['messages'] ?? null;
        self::assertIsArray($messages);

        $files = [$root . '/chevalier-sso.php'];
        foreach (['src', 'templates'] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/(?:__|esc_html__|esc_attr__|esc_html_e|esc_attr_e|_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'chevalier-sso'\\s*\\)/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $text) {
                $text = str_replace("\\'", "'", $text);
                if (!isset($messages[$text])) {
                    $missing[] = $text;
                }
            }
        }
        self::assertSame([], $missing, 'texts without German translation');
    }

    #[Test]
    public function theSettingsPageIsShownInGerman(): void
    {
        // As switch_to_locale() does (it requires the language pack of WordPress itself).
        do_action('change_locale', 'de_DE');
        try {
            $_GET = ['page' => SettingsPage::SLUG, 'view' => 'new'];
            $html = $this->render();
        } finally {
            do_action('change_locale', 'en_US');
        }

        self::assertStringContainsString('Anbieter hinzufügen', $html);
        self::assertStringContainsString('Vorlage verwenden', $html);
    }

    private static function createUser(string $login): int
    {
        $id = wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.org']);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function stored(string $identifier): array
    {
        $stored = get_option(ProviderRepository::OPTION);
        self::assertIsArray($stored);
        self::assertIsArray($stored[$identifier] ?? null);

        return $stored[$identifier];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function path(array $data, string ...$keys): mixed
    {
        $value = $data;
        foreach ($keys as $key) {
            $value = \is_array($value) ? ($value[$key] ?? null) : null;
        }

        return $value;
    }

    private function render(): string
    {
        ob_start();
        $this->page->render();

        return (string) ob_get_clean();
    }

    /**
     * Posts to an admin action and returns the redirect target.
     *
     * @param array<string, mixed>  $data
     * @param (callable(): void)|null $handler
     */
    private function post(string $action, array $data, ?string $nonceAction = null, ?callable $handler = null): string
    {
        $nonce = wp_create_nonce($nonceAction ?? $action);
        $_POST = ['action' => $action, '_wpnonce' => $nonce] + self::slashed($data);
        $_REQUEST = $_POST;
        $handler ??= match ($action) {
            'chevalier_sso_save_provider' => $this->page->saveProvider(...),
            'chevalier_sso_delete_provider' => $this->page->deleteProvider(...),
            default => $this->page->saveSettings(...),
        };
        try {
            $handler();
        } catch (RedirectException $redirect) {
            return $redirect->location;
        }
        self::fail('The action did not redirect.');
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function input(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'keycloak',
            'title' => 'Company',
            'button_label' => 'Sign in',
            'enabled' => '1',
            'login_form' => '1',
            'logout_at_provider' => '1',
            'issuer' => 'https://op.test',
            'client_id' => 'wordpress',
            'authentication_method' => 'client_secret_basic',
            'client_secret' => self::CLIENT_SECRET,
            'scopes' => 'profile email',
            'pushed_authorization_requests' => '1',
            'request_objects' => '',
            'token_binding' => '',
            'access_rules' => 'groups = members',
            'access_match' => 'any',
            'provisioning_mode' => 'create_and_link',
        ];
    }

    /**
     * WordPress adds slashes to request data.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function slashed(array $data): array
    {
        $slashed = wp_slash($data);

        return \is_array($slashed) ? $slashed : [];
    }
}
