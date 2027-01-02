<?php

declare(strict_types=1);

namespace Sritterkh\WordPressChevalierSso\Admin;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\WordPressChevalierSso\Plugin;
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
        add_action('admin_post_chevalier_sso_unlink_identity', $this->unlink(...));
        add_action('admin_post_chevalier_sso_link_identity', $this->link(...));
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
        <h2 id="chevalier-sso-identities"><?php esc_html_e('Single sign-on', 'chevalier-sso'); ?></h2>
        <p class="description"><?php esc_html_e('Identities at login providers that sign in as this user. They are linked at the first login; unlink an identity to make the next login with it a first login again.', 'chevalier-sso'); ?></p>
        <table class="widefat striped" style="max-width: 60rem">
            <thead>
                <tr>
                    <th><?php esc_html_e('Provider', 'chevalier-sso'); ?></th>
                    <th><?php esc_html_e('Subject', 'chevalier-sso'); ?></th>
                    <th><?php esc_html_e('Issuer', 'chevalier-sso'); ?></th>
                    <th><?php esc_html_e('Last login', 'chevalier-sso'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($identities === []) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No linked identity.', 'chevalier-sso'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($identities as $hash => $identity) : ?>
                    <tr>
                        <td><?php echo esc_html(isset($providers[$identity['provider']]) ? $providers[$identity['provider']]->title : $identity['provider']); ?></td>
                        <td><code><?php echo esc_html($identity['sub']); ?></code></td>
                        <td><code><?php echo esc_html($identity['iss']); ?></code></td>
                        <td><?php echo esc_html(self::date($identity['last_login'])); ?></td>
                        <td>
                            <button type="submit" form="chevalier-sso-unlink-<?php echo esc_attr($hash); ?>" class="button-link button-link-delete"><?php esc_html_e('Unlink', 'chevalier-sso'); ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($providers !== []) : ?>
            <p>
                <label for="chevalier-sso-link-provider" class="screen-reader-text"><?php esc_html_e('Provider', 'chevalier-sso'); ?></label>
                <select id="chevalier-sso-link-provider" name="chevalier_sso_provider" form="chevalier-sso-link">
                    <?php foreach ($providers as $provider) : ?>
                        <option value="<?php echo esc_attr($provider->identifier); ?>"><?php echo esc_html($provider->title); ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="chevalier-sso-link-subject" class="screen-reader-text"><?php esc_html_e('Subject', 'chevalier-sso'); ?></label>
                <input type="text" id="chevalier-sso-link-subject" name="chevalier_sso_subject" form="chevalier-sso-link" class="regular-text code" placeholder="<?php esc_attr_e('Subject ("sub") at the provider', 'chevalier-sso'); ?>">
                <button type="submit" form="chevalier-sso-link" class="button"><?php esc_html_e('Link identity', 'chevalier-sso'); ?></button>
            </p>
        <?php endif; ?>
        <?php
        // The forms are placed after the profile form (HTML forms cannot be nested) and addressed with "form".
        add_action('admin_footer', static function () use ($user, $identities, $action): void {
            foreach (array_keys($identities) as $hash) {
                echo '<form id="chevalier-sso-unlink-' . esc_attr($hash) . '" method="post" action="' . esc_url($action) . '">'
                    . '<input type="hidden" name="action" value="chevalier_sso_unlink_identity">'
                    . '<input type="hidden" name="user_id" value="' . esc_attr((string) $user->ID) . '">'
                    . '<input type="hidden" name="identity" value="' . esc_attr($hash) . '">'
                    . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('chevalier_sso_unlink_identity_' . $user->ID)) . '">'
                    . '</form>';
            }
            echo '<form id="chevalier-sso-link" method="post" action="' . esc_url($action) . '">'
                . '<input type="hidden" name="action" value="chevalier_sso_link_identity">'
                . '<input type="hidden" name="user_id" value="' . esc_attr((string) $user->ID) . '">'
                . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('chevalier_sso_link_identity_' . $user->ID)) . '">'
                . '</form>';
        });
    }

    public function unlink(): void
    {
        $userId = self::userId();
        check_admin_referer('chevalier_sso_unlink_identity_' . $userId);
        $this->authorize($userId);
        $hash = isset($_POST['identity']) && \is_string($_POST['identity']) ? sanitize_key(wp_unslash($_POST['identity'])) : '';
        $this->plugin->identities()->unlink($userId, $hash);
        $this->back($userId, 'unlinked');
    }

    public function link(): void
    {
        $userId = self::userId();
        check_admin_referer('chevalier_sso_link_identity_' . $userId);
        $this->authorize($userId);
        $identifier = isset($_POST['chevalier_sso_provider']) && \is_string($_POST['chevalier_sso_provider']) ? sanitize_key(wp_unslash($_POST['chevalier_sso_provider'])) : '';
        $subject = isset($_POST['chevalier_sso_subject']) && \is_string($_POST['chevalier_sso_subject']) ? trim(sanitize_text_field(wp_unslash($_POST['chevalier_sso_subject']))) : '';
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
        $notice = isset($_GET['chevalier_sso_notice']) && \is_string($_GET['chevalier_sso_notice']) ? sanitize_key(wp_unslash($_GET['chevalier_sso_notice'])) : '';
        $messages = [
            'linked' => ['success', __('The identity was linked.', 'chevalier-sso')],
            'unlinked' => ['success', __('The identity was unlinked.', 'chevalier-sso')],
            'link_invalid' => ['error', __('Select a provider and enter the subject of the user at the provider.', 'chevalier-sso')],
            'link_taken' => ['error', __('This identity is already linked to another user.', 'chevalier-sso')],
        ];
        if (isset($messages[$notice])) {
            \printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($messages[$notice][0]), esc_html($messages[$notice][1]));
        }
    }

    private static function date(int $timestamp): string
    {
        $format = implode(' ', array_filter([get_option('date_format'), get_option('time_format')], \is_string(...)));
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
            wp_die(esc_html__('You are not allowed to change the linked identities.', 'chevalier-sso'), 403);
        }
    }

    private function back(int $userId, string $notice): never
    {
        $url = $userId === get_current_user_id() ? admin_url('profile.php') : add_query_arg('user_id', (string) $userId, admin_url('user-edit.php'));
        wp_safe_redirect(add_query_arg('chevalier_sso_notice', $notice, $url) . '#chevalier-sso-identities', 303);
        exit;
    }
}
