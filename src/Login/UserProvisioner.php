<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Login;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OpenIdConnect\AuthenticationResult;
use Sritterkh\WordPressChevalierSso\Configuration\Provider;
use Sritterkh\WordPressChevalierSso\Configuration\ProvisioningMode;
use Sritterkh\WordPressChevalierSso\Configuration\ProvisioningOptions;
use Sritterkh\WordPressChevalierSso\Configuration\RoleMappingRule;
use WP_User;
use wpdb;

\defined('ABSPATH') || exit;

/**
 * Resolves, links, creates and updates the WordPress user for a validated authentication.
 *
 * Order: existing identity → (optional) user with the same verified e-mail address → new user, depending on the
 * provider's provisioning mode. Mapped fields and roles are updated on every login.
 */
final class UserProvisioner
{
    public function __construct(
        private readonly IdentityRepository $identities,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @throws ProvisioningException
     */
    public function provision(Provider $provider, AuthenticationResult $result): ProvisionedUser
    {
        $options = $provider->provisioning;
        $issuer = $result->idToken->issuer();
        $subject = $result->idToken->subject();
        $claims = ClaimSet::fromResult($result);
        $now = $this->clock->now()->getTimestamp();

        // Checked at every login, before a user is looked up: linked users who no longer meet them are refused too.
        if (!$options->access->allows($claims)) {
            throw ProvisioningException::accessDenied();
        }

        $userId = $this->identities->findUserId($issuer, $subject);
        $user = $userId !== null ? get_userdata($userId) : false;
        if ($user instanceof WP_User) {
            $this->identities->touch($user->ID, $issuer, $subject, $now);

            return new ProvisionedUser($this->update($this->ensureMembership($user, $options), $options, $claims), false);
        }

        if ($options->linkByVerifiedEmail && $options->mode !== ProvisioningMode::Create) {
            $user = self::findByVerifiedEmail($claims);
            if ($user !== null) {
                $this->identities->link($user->ID, $provider->identifier, $issuer, $subject, $now);
                $this->logger->info('Linked user {user} to an identity of provider "{provider}" by verified e-mail address.', ['user' => $user->ID, 'provider' => $provider->identifier]);

                return new ProvisionedUser($this->update($this->ensureMembership($user, $options), $options, $claims), false);
            }
        }

        if ($options->mode === ProvisioningMode::Link) {
            throw ProvisioningException::notLinked();
        }

        $user = $this->create($provider, $claims, $subject);
        $this->identities->link($user->ID, $provider->identifier, $issuer, $subject, $now);
        $this->logger->info('Created user {user} for an identity of provider "{provider}".', ['user' => $user->ID, 'provider' => $provider->identifier]);

        return new ProvisionedUser($user, true);
    }

    /**
     * Removes a user created by a login that was refused afterwards, with its linked identity (user meta).
     */
    public function remove(WP_User $user): void
    {
        if (is_multisite()) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
            wpmu_delete_user($user->ID);
        } else {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user->ID);
        }
        $this->logger->info('Removed user {user}, created by a refused login.', ['user' => $user->ID]);
    }

    /**
     */
    private function create(Provider $provider, ClaimSet $claims, string $subject): WP_User
    {
        $options = $provider->provisioning;
        $fields = self::profileFields($options, $claims);
        $userId = wp_insert_user([
            'user_login' => self::uniqueUsername(self::usernameCandidate($options, $claims, $subject)),
            // A random, never disclosed password: the account is used through OpenID Connect.
            'user_pass' => wp_generate_password(64, true, true),
            'role' => self::defaultRole($options),
        ] + $fields);
        if (is_wp_error($userId)) {
            throw ProvisioningException::notCreated('The user cannot be created: ' . esc_html($userId->get_error_message()));
        }
        $user = get_userdata($userId);
        if (!$user instanceof WP_User) {
            throw ProvisioningException::notCreated('The new user cannot be read back.'); // @codeCoverageIgnore
        }

        $this->applyRoleMapping($user, $options, $claims);
        $this->updateMeta($user, $options, $claims);

        return $user;
    }

    /**
     * In a multisite network, a user who is not a member of this site becomes one, unless the provider only links.
     */
    private function ensureMembership(WP_User $user, ProvisioningOptions $options): WP_User
    {
        if (is_multisite() && is_user_spammy($user)) {
            throw ProvisioningException::notAllowed('The user is marked as spammer.');
        }
        if (!is_multisite() || is_user_member_of_blog($user->ID)) {
            return $user;
        }
        if ($options->mode === ProvisioningMode::Link) {
            throw ProvisioningException::notAllowed('The user is not a member of this site.');
        }
        add_user_to_blog(get_current_blog_id(), $user->ID, self::defaultRole($options));

        return new WP_User($user->ID);
    }

    /**
     */
    private function update(WP_User $user, ProvisioningOptions $options, ClaimSet $claims): WP_User
    {
        $changes = array_filter(
            self::profileFields($options, $claims),
            static fn(string $value, string $field): bool => !\is_string($user->get($field)) || $user->get($field) !== $value,
            \ARRAY_FILTER_USE_BOTH,
        );
        if ($changes !== []) {
            // The provider manages the address; WordPress does not need to notify the old one.
            add_filter('send_email_change_email', '__return_false');
            $result = wp_update_user(['ID' => $user->ID] + $changes);
            remove_filter('send_email_change_email', '__return_false');
            if (is_wp_error($result)) {
                $this->logger->warning('The profile of user {user} cannot be updated from claims: {message}', ['user' => $user->ID, 'message' => $result->get_error_message()]);
            }
            $user = new WP_User($user->ID);
        }

        $this->applyRoleMapping($user, $options, $claims);
        $this->updateMeta($user, $options, $claims);

        return $user;
    }

    /**
     * Profile fields from claims. The e-mail address is only taken if the provider does not mark it as unverified.
     *
     *
     * @return array{user_email?: string, first_name?: string, last_name?: string, display_name?: string, nickname?: string, user_url?: string, description?: string, locale?: string} fields of wp_insert_user()
     */
    private static function profileFields(ProvisioningOptions $options, ClaimSet $claims): array
    {
        $fields = [];
        foreach ($options->claimMapping as $field => $claim) {
            $target = ProvisioningOptions::PROFILE_FIELDS[$field] ?? null;
            $value = $claims->get($claim);
            if ($target === null || !\is_string($value) || $value === '') {
                continue;
            }
            if ($target === 'user_email' && ($claims->get('email_verified') === false || is_email($value) === false)) {
                continue;
            }
            if ($target === 'user_url' && preg_match('#^https?://#i', $value) !== 1) {
                continue;
            }
            $fields[$target] = mb_substr($value, 0, $target === 'description' ? 2000 : 100);
        }

        return $fields;
    }

    /**
     */
    private function updateMeta(WP_User $user, ProvisioningOptions $options, ClaimSet $claims): void
    {
        foreach ($options->claimMapping as $field => $claim) {
            if (!str_starts_with($field, ProvisioningOptions::META_PREFIX) || !ProvisioningOptions::isMappableField($field) || $claims->get($claim) === null) {
                continue;
            }
            $key = substr($field, \strlen(ProvisioningOptions::META_PREFIX));
            $wpdb = $GLOBALS['wpdb'] ?? null;
            if (!$wpdb instanceof wpdb || str_starts_with($key, $wpdb->get_blog_prefix())) {
                continue; // per-site keys such as capabilities
            }
            $value = $claims->get($claim);
            if (\is_scalar($value) || \is_array($value)) {
                update_user_meta($user->ID, $key, $value);
            }
        }
    }

    /**
     * Adds roles whose rules match; with role synchronisation, removes mapped roles whose rules no longer match.
     *
     */
    private function applyRoleMapping(WP_User $user, ProvisioningOptions $options, ClaimSet $claims): void
    {
        if ($options->roleMapping === []) {
            return;
        }
        $granted = array_unique(\array_map(static fn(RoleMappingRule $rule): string => $rule->role, array_filter($options->roleMapping, static fn(RoleMappingRule $rule): bool => $rule->matches($claims))));
        $managed = array_unique(\array_map(static fn(RoleMappingRule $rule): string => $rule->role, $options->roleMapping));

        foreach ($granted as $role) {
            if (!\in_array($role, $user->roles, true) && wp_roles()->is_role($role)) {
                $user->add_role($role);
            }
        }
        if ($options->synchronizeRoles) {
            foreach (array_diff($managed, $granted) as $role) {
                if (\in_array($role, $user->roles, true)) {
                    $user->remove_role($role);
                }
            }
        }
    }

    /**
     */
    private static function findByVerifiedEmail(ClaimSet $claims): ?WP_User
    {
        $email = $claims->get('email');
        if ($claims->get('email_verified') !== true || !\is_string($email) || is_email($email) === false) {
            return null;
        }
        $user = get_user_by('email', $email);

        return $user instanceof WP_User ? $user : null;
    }

    private static function defaultRole(ProvisioningOptions $options): string
    {
        $role = $options->defaultRole ?? get_option('default_role', 'subscriber');
        $role = \is_string($role) ? $role : 'subscriber';

        return wp_roles()->is_role($role) ? $role : 'subscriber';
    }

    /**
     */
    private static function usernameCandidate(ProvisioningOptions $options, ClaimSet $claims, string $subject): string
    {
        $candidate = $claims->get($options->usernameClaim) ?? $claims->get('preferred_username') ?? $claims->get('email');
        $candidate = \is_string($candidate) ? sanitize_user($candidate, true) : '';
        $candidate = mb_strtolower(mb_substr(trim($candidate), 0, 50));

        return $candidate !== '' ? $candidate : 'oidc-' . substr(hash('sha256', $subject), 0, 16);
    }

    private static function uniqueUsername(string $candidate): string
    {
        $username = $candidate;
        for ($suffix = 2; username_exists($username) !== false; ++$suffix) {
            $username = $candidate . '-' . $suffix;
        }

        return $username;
    }
}
