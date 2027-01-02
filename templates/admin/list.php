<?php
/**
 * Settings › OpenID Connect: the providers and the password login policy.
 *
 * @var array<string, \Sritterkh\WordPressChevalierSso\Configuration\Provider> $providers
 * @var array<string, string>                                                       $errors
 * @var \Sritterkh\WordPressChevalierSso\Configuration\PluginSettings          $settings
 * @var array<string, string>                                                       $roles
 * @var string                                                                      $assetsUrl
 */

use Sritterkh\WordPressChevalierSso\Admin\SettingsPage;
use Sritterkh\WordPressChevalierSso\Configuration\PasswordLogin;

defined('ABSPATH') || exit;
?>
<div class="wrap chevalier-sso-admin">
    <h1 class="wp-heading-inline"><?php esc_html_e('OpenID Connect', 'chevalier-sso'); ?></h1>
    <a href="<?php echo esc_url(SettingsPage::url(['view' => 'new'])); ?>" class="page-title-action"><?php esc_html_e('Add provider', 'chevalier-sso'); ?></a>
    <hr class="wp-header-end">
    <?php require __DIR__ . '/_notices.php'; ?>

    <?php foreach ($errors as $chevalier_sso_identifier => $chevalier_sso_message) : ?>
        <div class="notice notice-warning">
            <p>
                <?php
                /* translators: %s: identifier of the provider */
                echo esc_html(sprintf(__('The provider "%s" is invalid and not offered:', 'chevalier-sso'), $chevalier_sso_identifier));
        ?>
                <?php echo esc_html($chevalier_sso_message); ?>
            </p>
        </div>
    <?php endforeach; ?>

    <?php if ($providers === []) : ?>
        <div class="chevalier-sso-empty">
            <h2><?php esc_html_e('No login provider yet', 'chevalier-sso'); ?></h2>
            <p><?php esc_html_e('Add your identity provider to let users sign in with their account there.', 'chevalier-sso'); ?></p>
            <p><a href="<?php echo esc_url(SettingsPage::url(['view' => 'new'])); ?>" class="button button-primary"><?php esc_html_e('Add provider', 'chevalier-sso'); ?></a></p>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped" id="chevalier-sso-providers">
            <thead>
                <tr>
                    <th scope="col" class="column-primary"><?php esc_html_e('Provider', 'chevalier-sso'); ?></th>
                    <th scope="col"><?php esc_html_e('Identifier', 'chevalier-sso'); ?></th>
                    <th scope="col"><?php esc_html_e('Source', 'chevalier-sso'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'chevalier-sso'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($providers as $chevalier_sso_provider) : ?>
                    <tr data-chevalier-sso-provider="<?php echo esc_attr($chevalier_sso_provider->identifier); ?>">
                        <td class="column-primary">
                            <img src="<?php echo esc_url($assetsUrl . 'icons/' . $chevalier_sso_provider->type->icon()); ?>" alt="" width="20" height="20" class="chevalier-sso-icon">
                            <strong><a href="<?php echo esc_url(SettingsPage::url(['view' => 'show', 'provider' => $chevalier_sso_provider->identifier])); ?>"><?php echo esc_html($chevalier_sso_provider->title); ?></a></strong>
                            <div class="row-actions">
                                <span><a href="<?php echo esc_url(SettingsPage::url(['view' => 'show', 'provider' => $chevalier_sso_provider->identifier])); ?>"><?php esc_html_e('Test and assess', 'chevalier-sso'); ?></a></span>
                                <?php if (!$chevalier_sso_provider->isReadOnly()) : ?>
                                    | <span><a href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'provider' => $chevalier_sso_provider->identifier])); ?>"><?php esc_html_e('Edit', 'chevalier-sso'); ?></a></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><code><?php echo esc_html($chevalier_sso_provider->identifier); ?></code></td>
                        <td><?php $chevalier_sso_provider->isReadOnly() ? esc_html_e('Code (read-only)', 'chevalier-sso') : esc_html_e('Settings', 'chevalier-sso'); ?></td>
                        <td>
                            <?php if ($chevalier_sso_provider->enabled) : ?>
                                <span class="chevalier-sso-badge chevalier-sso-badge--success"><?php esc_html_e('Active', 'chevalier-sso'); ?></span>
                            <?php else : ?>
                                <span class="chevalier-sso-badge"><?php esc_html_e('Disabled', 'chevalier-sso'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="description"><?php esc_html_e('Providers can also be defined in code (constant CHEVALIER_SSO_CONFIG or the filter chevalier_sso_providers); they appear here read-only.', 'chevalier-sso'); ?></p>

    <h2><?php esc_html_e('Password logins', 'chevalier-sso'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="chevalier_sso_save_settings">
        <?php wp_nonce_field('chevalier_sso_save_settings'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Who may sign in with a password', 'chevalier-sso'); ?></th>
                <td>
                    <fieldset>
                        <?php
                $chevalier_sso_modes = [
                    PasswordLogin::Allowed->value => __('Everybody', 'chevalier-sso'),
                    PasswordLogin::DisabledForLinkedUsers->value => __('Users not linked to a login provider', 'chevalier-sso'),
                    PasswordLogin::DisabledForRoles->value => __('Users without the roles selected below', 'chevalier-sso'),
                    PasswordLogin::Disabled->value => __('Nobody: only login providers', 'chevalier-sso'),
                ];
foreach ($chevalier_sso_modes as $chevalier_sso_value => $chevalier_sso_label) :
    ?>
                            <label><input type="radio" name="password_login" value="<?php echo esc_attr($chevalier_sso_value); ?>" <?php checked($settings->passwordLogin->value, $chevalier_sso_value); ?>> <?php echo esc_html($chevalier_sso_label); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php esc_html_e('Application passwords are not affected. In an emergency, define CHEVALIER_SSO_ALLOW_PASSWORD_LOGIN in wp-config.php to allow password logins again.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Roles that must use a login provider', 'chevalier-sso'); ?></th>
                <td>
                    <fieldset>
                        <?php foreach ($roles as $chevalier_sso_role => $chevalier_sso_name) : ?>
                            <label><input type="checkbox" name="password_login_roles[]" value="<?php echo esc_attr($chevalier_sso_role); ?>" <?php checked(in_array($chevalier_sso_role, $settings->passwordLoginRoles, true)); ?>> <?php echo esc_html(translate_user_role($chevalier_sso_name)); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save settings', 'chevalier-sso')); ?>
    </form>
</div>
