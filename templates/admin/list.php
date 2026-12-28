<?php
/**
 * Settings › OpenID Connect: the providers and the password login policy.
 *
 * @var array<string, \Sritterkh\WordPressOidcAuthentication\Configuration\Provider> $providers
 * @var array<string, string>                                                       $errors
 * @var \Sritterkh\WordPressOidcAuthentication\Configuration\PluginSettings          $settings
 * @var array<string, string>                                                       $roles
 * @var string                                                                      $assetsUrl
 */

use Sritterkh\WordPressOidcAuthentication\Admin\SettingsPage;
use Sritterkh\WordPressOidcAuthentication\Configuration\PasswordLogin;

defined('ABSPATH') || exit;
?>
<div class="wrap oidcauthentication-admin">
    <h1 class="wp-heading-inline"><?php esc_html_e('OpenID Connect', 'oidcauthentication'); ?></h1>
    <a href="<?php echo esc_url(SettingsPage::url(['view' => 'new'])); ?>" class="page-title-action"><?php esc_html_e('Add provider', 'oidcauthentication'); ?></a>
    <hr class="wp-header-end">
    <?php require __DIR__ . '/_notices.php'; ?>

    <?php foreach ($errors as $oidcauthentication_identifier => $oidcauthentication_message) : ?>
        <div class="notice notice-warning">
            <p>
                <?php
                /* translators: %s: identifier of the provider */
                echo esc_html(sprintf(__('The provider "%s" is invalid and not offered:', 'oidcauthentication'), $oidcauthentication_identifier));
        ?>
                <?php echo esc_html($oidcauthentication_message); ?>
            </p>
        </div>
    <?php endforeach; ?>

    <?php if ($providers === []) : ?>
        <div class="oidcauthentication-empty">
            <h2><?php esc_html_e('No login provider yet', 'oidcauthentication'); ?></h2>
            <p><?php esc_html_e('Add your identity provider to let users sign in with their account there.', 'oidcauthentication'); ?></p>
            <p><a href="<?php echo esc_url(SettingsPage::url(['view' => 'new'])); ?>" class="button button-primary"><?php esc_html_e('Add provider', 'oidcauthentication'); ?></a></p>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped" id="oidcauthentication-providers">
            <thead>
                <tr>
                    <th scope="col" class="column-primary"><?php esc_html_e('Provider', 'oidcauthentication'); ?></th>
                    <th scope="col"><?php esc_html_e('Identifier', 'oidcauthentication'); ?></th>
                    <th scope="col"><?php esc_html_e('Source', 'oidcauthentication'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'oidcauthentication'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($providers as $oidcauthentication_provider) : ?>
                    <tr data-oidcauthentication-provider="<?php echo esc_attr($oidcauthentication_provider->identifier); ?>">
                        <td class="column-primary">
                            <img src="<?php echo esc_url($assetsUrl . 'icons/' . $oidcauthentication_provider->type->icon()); ?>" alt="" width="20" height="20" class="oidcauthentication-icon">
                            <strong><a href="<?php echo esc_url(SettingsPage::url(['view' => 'show', 'provider' => $oidcauthentication_provider->identifier])); ?>"><?php echo esc_html($oidcauthentication_provider->title); ?></a></strong>
                            <div class="row-actions">
                                <span><a href="<?php echo esc_url(SettingsPage::url(['view' => 'show', 'provider' => $oidcauthentication_provider->identifier])); ?>"><?php esc_html_e('Test and assess', 'oidcauthentication'); ?></a></span>
                                <?php if (!$oidcauthentication_provider->isReadOnly()) : ?>
                                    | <span><a href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'provider' => $oidcauthentication_provider->identifier])); ?>"><?php esc_html_e('Edit', 'oidcauthentication'); ?></a></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><code><?php echo esc_html($oidcauthentication_provider->identifier); ?></code></td>
                        <td><?php $oidcauthentication_provider->isReadOnly() ? esc_html_e('Code (read-only)', 'oidcauthentication') : esc_html_e('Settings', 'oidcauthentication'); ?></td>
                        <td>
                            <?php if ($oidcauthentication_provider->enabled) : ?>
                                <span class="oidcauthentication-badge oidcauthentication-badge--success"><?php esc_html_e('Active', 'oidcauthentication'); ?></span>
                            <?php else : ?>
                                <span class="oidcauthentication-badge"><?php esc_html_e('Disabled', 'oidcauthentication'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="description"><?php esc_html_e('Providers can also be defined in code (constant OIDCAUTHENTICATION_CONFIG or the filter oidcauthentication_providers); they appear here read-only.', 'oidcauthentication'); ?></p>

    <h2><?php esc_html_e('Password logins', 'oidcauthentication'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="oidcauthentication_save_settings">
        <?php wp_nonce_field('oidcauthentication_save_settings'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Who may sign in with a password', 'oidcauthentication'); ?></th>
                <td>
                    <fieldset>
                        <?php
                $oidcauthentication_modes = [
                    PasswordLogin::Allowed->value => __('Everybody', 'oidcauthentication'),
                    PasswordLogin::DisabledForLinkedUsers->value => __('Users not linked to a login provider', 'oidcauthentication'),
                    PasswordLogin::DisabledForRoles->value => __('Users without the roles selected below', 'oidcauthentication'),
                    PasswordLogin::Disabled->value => __('Nobody: only login providers', 'oidcauthentication'),
                ];
foreach ($oidcauthentication_modes as $oidcauthentication_value => $oidcauthentication_label) :
    ?>
                            <label><input type="radio" name="password_login" value="<?php echo esc_attr($oidcauthentication_value); ?>" <?php checked($settings->passwordLogin->value, $oidcauthentication_value); ?>> <?php echo esc_html($oidcauthentication_label); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php esc_html_e('Application passwords are not affected. In an emergency, define OIDCAUTHENTICATION_ALLOW_PASSWORD_LOGIN in wp-config.php to allow password logins again.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Roles that must use a login provider', 'oidcauthentication'); ?></th>
                <td>
                    <fieldset>
                        <?php foreach ($roles as $oidcauthentication_role => $oidcauthentication_name) : ?>
                            <label><input type="checkbox" name="password_login_roles[]" value="<?php echo esc_attr($oidcauthentication_role); ?>" <?php checked(in_array($oidcauthentication_role, $settings->passwordLoginRoles, true)); ?>> <?php echo esc_html(translate_user_role($oidcauthentication_name)); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save settings', 'oidcauthentication')); ?>
    </form>
</div>
