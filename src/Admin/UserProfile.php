<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Admin;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\WordPressOidcAuthentication\Plugin;
use WP_User;

\defined('ABSPATH') || exit;

/**
 * The section "Single sign-on" of user profiles: the linked identities of the user. Administrators can unlink an
 * identity or link one manually (provider and subject). Whoever signs in with a linked identity uses the user, so
 * only users with "manage_options" see and change links.
 */
final class UserProfile
{
    public function __construct(private readonly Plugin $plugin) {}

    public function register(): void
    {
        add_action('show_user_profile', $this->render(...));
        add_action('edit_user_profile', $this->render(...));
        add_action('admin_post_oidcauthentication_unlink_identity', $this->unlink(...));
        add_action('admin_post_oidcauthentication_link_identity', $this->link(...));
        add_action('admin_notices', $this->notice(...));
    }

    public function render(WP_User $user): void
    {
        if (!current_user_can(SettingsPage::CAPABILITY)) {
            return;
        }
        $identities = $this->plugin->identities()->identitiesOf($user->ID);
        $providers = $this->plugin->providers()->all();
        $action = admin_url('admin-post.php');
        ?>
        <h2 id="oidcauthentication-identities"><?php esc_html_e('Single sign-on', 'oidcauthentication'); ?></h2>
        <p class="description"><?php esc_html_e('Identities at login providers that sign in as this user. They are linked at the first login; unlink an identity to make the next login with it a first login again.', 'oidcauthentication'); ?></p>
        <table class="widefat striped" style="max-width: 60rem">
            <thead>
                <tr>
                    <th><?php esc_html_e('Provider', 'oidcauthentication'); ?></th>
                    <th><?php esc_html_e('Subject', 'oidcauthentication'); ?></th>
                    <th><?php esc_html_e('Issuer', 'oidcauthentication'); ?></th>
                    <th><?php esc_html_e('Last login', 'oidcauthentication'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($identities === []) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No linked identity.', 'oidcauthentication'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($identities as $hash => $identity) : ?>
                    <tr>
                        <td><?php echo esc_html(isset($providers[$identity['provider']]) ? $providers[$identity['provider']]->title : $identity['provider']); ?></td>
                        <td><code><?php echo esc_html($identity['sub']); ?></code></td>
                        <td><code><?php echo esc_html($identity['iss']); ?></code></td>
                        <td><?php echo esc_html(self::date($identity['last_login'])); ?></td>
                        <td>
                            <button type="submit" form="oidcauthentication-unlink-<?php echo esc_attr($hash); ?>" class="button-link button-link-delete"><?php esc_html_e('Unlink', 'oidcauthentication'); ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($providers !== []) : ?>
            <p>
                <label for="oidcauthentication-link-provider" class="screen-reader-text"><?php esc_html_e('Provider', 'oidcauthentication'); ?></label>
                <select id="oidcauthentication-link-provider" name="oidcauthentication_provider" form="oidcauthentication-link">
                    <?php foreach ($providers as $provider) : ?>
                        <option value="<?php echo esc_attr($provider->identifier); ?>"><?php echo esc_html($provider->title); ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="oidcauthentication-link-subject" class="screen-reader-text"><?php esc_html_e('Subject', 'oidcauthentication'); ?></label>
                <input type="text" id="oidcauthentication-link-subject" name="oidcauthentication_subject" form="oidcauthentication-link" class="regular-text code" placeholder="<?php esc_attr_e('Subject ("sub") at the provider', 'oidcauthentication'); ?>">
                <button type="submit" form="oidcauthentication-link" class="button"><?php esc_html_e('Link identity', 'oidcauthentication'); ?></button>
            </p>
        <?php endif; ?>
        <?php
        // The forms are placed after the profile form (HTML forms cannot be nested) and addressed with "form".
        add_action('admin_footer', static function () use ($user, $identities, $action): void {
            foreach (array_keys($identities) as $hash) {
                echo '<form id="oidcauthentication-unlink-' . esc_attr($hash) . '" method="post" action="' . esc_url($action) . '">'
                    . '<input type="hidden" name="action" value="oidcauthentication_unlink_identity">'
                    . '<input type="hidden" name="user_id" value="' . esc_attr((string) $user->ID) . '">'
                    . '<input type="hidden" name="identity" value="' . esc_attr($hash) . '">'
                    . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('oidcauthentication_unlink_identity_' . $user->ID)) . '">'
                    . '</form>';
            }
            echo '<form id="oidcauthentication-link" method="post" action="' . esc_url($action) . '">'
                . '<input type="hidden" name="action" value="oidcauthentication_link_identity">'
                . '<input type="hidden" name="user_id" value="' . esc_attr((string) $user->ID) . '">'
                . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('oidcauthentication_link_identity_' . $user->ID)) . '">'
                . '</form>';
        });
    }

    public function unlink(): void
    {
        $userId = self::userId();
        check_admin_referer('oidcauthentication_unlink_identity_' . $userId);
        $this->authorize($userId);
        $hash = isset($_POST['identity']) && \is_string($_POST['identity']) ? sanitize_key(wp_unslash($_POST['identity'])) : '';
        $this->plugin->identities()->unlink($userId, $hash);
        $this->back($userId, 'unlinked');
    }

    public function link(): void
    {
        $userId = self::userId();
        check_admin_referer('oidcauthentication_link_identity_' . $userId);
        $this->authorize($userId);
        $identifier = isset($_POST['oidcauthentication_provider']) && \is_string($_POST['oidcauthentication_provider']) ? sanitize_key(wp_unslash($_POST['oidcauthentication_provider'])) : '';
        $subject = isset($_POST['oidcauthentication_subject']) && \is_string($_POST['oidcauthentication_subject']) ? trim(sanitize_text_field(wp_unslash($_POST['oidcauthentication_subject']))) : '';
        $provider = $this->plugin->providers()->find($identifier);
        if ($provider === null || $subject === '') {
            $this->back($userId, 'link_invalid');
        }
        try {
            $issuer = $provider->issuer();
        } catch (OAuthException) {
            $this->back($userId, 'link_invalid');
        }
        $linked = $this->plugin->identities()->findUserId($issuer, $subject);
        if ($linked !== null && $linked !== $userId) {
            $this->back($userId, 'link_taken');
        }
        $this->plugin->identities()->link($userId, $provider->identifier, $issuer, $subject, time());
        $this->back($userId, 'linked');
    }

    public function notice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a message only
        $notice = isset($_GET['oidcauthentication_notice']) && \is_string($_GET['oidcauthentication_notice']) ? sanitize_key(wp_unslash($_GET['oidcauthentication_notice'])) : '';
        $messages = [
            'linked' => ['success', __('The identity was linked.', 'oidcauthentication')],
            'unlinked' => ['success', __('The identity was unlinked.', 'oidcauthentication')],
            'link_invalid' => ['error', __('Select a provider and enter the subject of the user at the provider.', 'oidcauthentication')],
            'link_taken' => ['error', __('This identity is already linked to another user.', 'oidcauthentication')],
        ];
        if (isset($messages[$notice])) {
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($messages[$notice][0]), esc_html($messages[$notice][1]));
        }
    }

    private static function date(int $timestamp): string
    {
        $format = implode(' ', array_filter([get_option('date_format'), get_option('time_format')], is_string(...)));
        $date = $timestamp > 0 ? wp_date($format !== '' ? $format : 'Y-m-d H:i', $timestamp) : false;

        return \is_string($date) ? $date : '–';
    }

    /**
     * The user whose identities are changed; part of the nonce action, which the caller verifies next.
     */
    private static function userId(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce action contains the user ID and is verified right after
        return isset($_POST['user_id']) && is_numeric($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    }

    private function authorize(int $userId): void
    {
        if (!current_user_can(SettingsPage::CAPABILITY) || !current_user_can('edit_user', $userId)) {
            wp_die(esc_html__('You are not allowed to change the linked identities.', 'oidcauthentication'), 403);
        }
    }

    private function back(int $userId, string $notice): never
    {
        $url = $userId === get_current_user_id() ? admin_url('profile.php') : add_query_arg('user_id', (string) $userId, admin_url('user-edit.php'));
        wp_safe_redirect(add_query_arg('oidcauthentication_notice', $notice, $url) . '#oidcauthentication-identities', 303);
        exit;
    }
}
