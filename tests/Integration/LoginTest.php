<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sritterkh\WordPressChevalierSso\Configuration\Provider;
use Sritterkh\WordPressChevalierSso\Configuration\ProviderRepository;
use Sritterkh\WordPressChevalierSso\Configuration\ProvisioningOptions;
use Sritterkh\WordPressChevalierSso\Environment\RelyingPartyFactory;
use Sritterkh\WordPressChevalierSso\Http\CookieTransactionStore;
use Sritterkh\WordPressChevalierSso\Http\EndpointController;
use Sritterkh\WordPressChevalierSso\Http\Endpoints;
use Sritterkh\WordPressChevalierSso\Http\PendingLogin;
use Sritterkh\WordPressChevalierSso\Login\IdentityRepository;
use Sritterkh\WordPressChevalierSso\Login\SignOn;
use Sritterkh\WordPressChevalierSso\Login\UserProvisioner;
use Sritterkh\WordPressChevalierSso\Plugin;
use Sritterkh\WordPressChevalierSso\Session\SessionState;
use Sritterkh\WordPressChevalierSso\Session\SessionStore;
use WP_Error;
use WP_Session_Tokens;
use WP_User;

#[CoversClass(EndpointController::class)]
#[CoversClass(Endpoints::class)]
#[CoversClass(CookieTransactionStore::class)]
#[CoversClass(PendingLogin::class)]
#[CoversClass(SignOn::class)]
#[CoversClass(UserProvisioner::class)]
#[CoversClass(IdentityRepository::class)]
#[CoversClass(SessionStore::class)]
#[CoversClass(SessionState::class)]
#[CoversClass(RelyingPartyFactory::class)]
#[CoversClass(ProviderRepository::class)]
#[CoversClass(Provider::class)]
#[CoversClass(ProvisioningOptions::class)]
#[CoversClass(Plugin::class)]
final class LoginTest extends IntegrationTestCase
{
    #[Test]
    public function aFirstLoginCreatesAndSignsInTheUser(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);

        $response = $this->login('company', 'https://example.org/members/');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://example.org/members/', $response->getHeaderLine('Location'));
        $user = wp_get_current_user();
        self::assertSame('alice', $user->user_login);
        self::assertSame('alice@example.org', $user->user_email);
        self::assertSame('Alice', $user->first_name);
        self::assertSame('Alice Example', $user->display_name);
        self::assertSame(['subscriber'], $user->roles);
        self::assertSame($user->ID, Plugin::instance()->identities()->findUserId('https://op.test', 'alice'));

        // The session knows how the user authenticated.
        self::assertCount(1, $this->loggedInCookies);
        $sessions = WP_Session_Tokens::get_instance($user->ID)->get_all();
        self::assertIsArray($sessions[0] ?? null);
        $state = SessionState::fromArray($sessions[0][SessionState::KEY] ?? null);
        self::assertSame('company', $state?->provider);
        self::assertSame('alice', $state->subject);
    }

    #[Test]
    public function laterLoginsReuseAndUpdateTheLinkedUser(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $userId = get_current_user_id();
        wp_update_user(['ID' => $userId, 'first_name' => 'Changed']);
        wp_set_current_user(0);

        $response = $this->login('company');

        self::assertSame($userId, get_current_user_id());
        self::assertSame('Alice', new WP_User($userId)->first_name);
        self::assertSame('https://example.org/wp-admin/profile.php', $response->getHeaderLine('Location'), 'subscribers go to their profile');
        self::assertCount(1, get_users(['search' => 'alice*']));
    }

    #[Test]
    public function linkOnlyProvidersRefuseUnknownIdentities(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['provisioning' => ['mode' => 'link']])]);

        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=user_not_linked', $response->getHeaderLine('Location'));
        self::assertSame(0, get_current_user_id());
    }

    #[Test]
    public function verifiedEmailsLinkExistingUsersOnlyWhenEnabled(): void
    {
        $existing = wp_insert_user(['user_login' => 'alice.existing', 'user_pass' => 'x', 'user_email' => 'alice@example.org']);
        self::assertIsInt($existing);

        $this->configureProviders(['company' => self::providerConfig(['provisioning' => ['link_by_verified_email' => true]])]);
        $this->login('company');

        self::assertSame($existing, get_current_user_id());
    }

    #[Test]
    public function usersCannotBeCreatedWithTheAddressOfAnotherUser(): void
    {
        wp_insert_user(['user_login' => 'alice.existing', 'user_pass' => 'x', 'user_email' => 'alice@example.org']);
        $this->configureProviders(['company' => self::providerConfig()]);

        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=user_not_created', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function rolesAreMappedAndSynchronisedFromClaims(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['provisioning' => [
            'role_mapping' => [['claim' => 'groups', 'value' => 'members', 'role' => 'author'], ['claim' => 'groups', 'value' => 'editors', 'role' => 'editor']],
            'role_sync' => 'sync',
        ]])]);
        $this->login('company');
        $userId = get_current_user_id();
        self::assertEqualsCanonicalizing(['subscriber', 'author'], new WP_User($userId)->roles);

        new WP_User($userId)->add_role('editor');
        wp_set_current_user(0);
        $this->login('company');

        self::assertEqualsCanonicalizing(['subscriber', 'author'], new WP_User($userId)->roles, 'mapped roles no longer granted are removed');
    }

    #[Test]
    public function mappingsReadClaimsOfTheAccessTokenAndTheUserInfoResponse(): void
    {
        $this->provider
            ->issueJwtAccessTokens(['alice' => ['realm_access' => ['roles' => ['member', 'editor']]]])
            ->addUserInfoClaims('alice', ['department' => 'Sales']);
        $this->configureProviders(['company' => self::providerConfig(['provisioning' => [
            'access' => [['claim' => 'access_token:realm_access.roles', 'value' => 'member']],
            'role_mapping' => [['claim' => 'access_token:realm_access.roles', 'value' => 'editor', 'role' => 'editor']],
            'claim_mapping' => ['email' => 'email', 'meta.department' => 'userinfo:department'],
        ]])]);

        $this->login('company');

        $userId = get_current_user_id();
        self::assertEqualsCanonicalizing(['subscriber', 'editor'], new WP_User($userId)->roles);
        self::assertSame('Sales', get_user_meta($userId, 'department', true));

        wp_set_current_user(0);
        $this->provider->issueJwtAccessTokens(['alice' => ['realm_access' => ['roles' => ['guest']]]]);
        self::assertStringContainsString('chevalier_sso_error=access_denied', $this->login('company')->getHeaderLine('Location'));
    }

    #[Test]
    public function accessConditionsDecideWhoMaySignIn(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['provisioning' => ['access' => [['claim' => 'groups', 'value' => 'members']]]])]);
        $this->login('company');
        $userId = get_current_user_id();
        self::assertGreaterThan(0, $userId, 'alice is a member');

        wp_set_current_user(0);
        $this->provider->addUser('alice', ['email' => 'alice@example.org', 'email_verified' => true, 'preferred_username' => 'alice', 'groups' => ['guests']]);
        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=access_denied', $response->getHeaderLine('Location'), 'linked users are refused as well');
        self::assertSame(0, get_current_user_id());
    }

    #[Test]
    public function filtersCanRefuseLogins(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        add_filter('chevalier_sso_authenticate', static fn(): WP_Error => new WP_Error('nope', 'Not today.'));

        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=user_not_allowed', $response->getHeaderLine('Location'));
        self::assertSame(0, get_current_user_id());
    }

    #[Test]
    public function refusedLoginsLeaveNoNewUserBehind(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        add_filter('chevalier_sso_authenticate', static fn(): WP_Error => new WP_Error('nope', 'Not today.'));

        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=user_not_allowed', $response->getHeaderLine('Location'));
        self::assertSame([], get_users(['search' => 'alice*']));
        self::assertNull(Plugin::instance()->identities()->findUserId('https://op.test', 'alice'));
    }

    #[Test]
    public function loginsCanBeRefusedBeforeUsersAreChanged(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $this->login('company');
        $userId = get_current_user_id();
        wp_update_user(['ID' => $userId, 'first_name' => 'Changed']);
        wp_set_current_user(0);
        $seen = null;
        add_filter('chevalier_sso_pre_provision', static function (mixed $allowed, Provider $provider) use (&$seen): WP_Error {
            $seen = $provider->identifier;

            return new WP_Error('nope', 'Not today.');
        }, 10, 2);

        $response = $this->login('company');

        self::assertStringContainsString('chevalier_sso_error=user_not_allowed', $response->getHeaderLine('Location'));
        self::assertSame('company', $seen);
        self::assertSame(0, get_current_user_id());
        self::assertSame('Changed', new WP_User($userId)->first_name, 'the profile is not updated');
    }

    #[Test]
    public function deniedLoginsReturnToTheLoginPageWithAnError(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $start = $this->endpoint('login', ['provider' => 'company', 'redirect_to' => '/members/']);

        $response = $this->returnFromProvider($this->provider->deny($start->getHeaderLine('Location')), self::transactionCookie($start));

        $location = $response->getHeaderLine('Location');
        self::assertStringStartsWith('https://example.org/wp-login.php?', $location);
        self::assertStringContainsString('chevalier_sso_error=protocol.access_denied', $location);
        self::assertStringContainsString('redirect_to=' . rawurlencode('/members/'), $location);
    }

    #[Test]
    public function callbacksWithoutTheTransactionCookieAreRejected(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);
        $start = $this->endpoint('login', ['provider' => 'company']);

        $response = $this->returnFromProvider($this->provider->authorize($start->getHeaderLine('Location')), []);

        self::assertStringContainsString('chevalier_sso_error=transaction.not_found', $response->getHeaderLine('Location'));
        self::assertSame(0, get_current_user_id());
    }

    #[Test]
    public function foreignTargetsAreReplacedByTheDefault(): void
    {
        $this->configureProviders(['company' => self::providerConfig()]);

        $response = $this->login('company', 'https://evil.example/');

        self::assertSame('https://example.org/wp-admin/profile.php', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function unknownAndDisabledProvidersAreNotFound(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['enabled' => false])]);

        self::assertSame(404, $this->endpoint('login', ['provider' => 'company'])->getStatusCode());
        self::assertSame(404, $this->endpoint('login', ['provider' => 'unknown'])->getStatusCode());
    }

    #[Test]
    public function pushedAuthorizationRequestsAreUsedWhenSupported(): void
    {
        $this->provider->requirePushedAuthorizationRequests();
        $this->configureProviders(['company' => self::providerConfig()]);

        $this->login('company');

        self::assertGreaterThan(0, get_current_user_id());
    }

    #[Test]
    public function requestObjectsArePassedByReference(): void
    {
        $this->provider->withMetadata(['pushed_authorization_request_endpoint' => null, 'require_pushed_authorization_requests' => false])->requireSignedRequestObjects();
        $this->configureProviders(['company' => self::providerConfig(['extensions' => ['jar' => ['by_reference' => true]]])]);
        $fetched = [];
        $this->provider->fetchRequestObjectsWith(function (string $uri) use (&$fetched): ?string {
            $fetched[] = $uri;
            parse_str((string) parse_url($uri, \PHP_URL_QUERY), $query);
            /** @var array<string, string> $query */
            $response = $this->endpoint('request-object', $query);

            return $response->getStatusCode() === 200 ? (string) $response->getBody() : null;
        });

        $this->login('company');

        self::assertGreaterThan(0, get_current_user_id());
        self::assertCount(1, $fetched);
        self::assertStringStartsWith('https://example.org/wp-login.php?action=chevalier-sso-request-object&provider=company&id=', $fetched[0]);
        self::assertSame(404, $this->endpoint('request-object', ['provider' => 'company', 'id' => 'unknown'])->getStatusCode());
    }

    #[Test]
    public function codeProvidersReplaceSettingsProviders(): void
    {
        $this->configureProviders(['company' => self::providerConfig(['title' => 'From settings'])]);
        add_filter('chevalier_sso_providers', static fn(array $providers): array => $providers + ['company' => self::providerConfig(['title' => 'From code'])]);
        Plugin::instance()->reset();

        $provider = Plugin::instance()->providers()->find('company');

        self::assertSame('From code', $provider?->title);
        self::assertTrue($provider->isReadOnly());
        remove_all_filters('chevalier_sso_providers');
    }
}
