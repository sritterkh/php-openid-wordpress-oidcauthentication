<?php
/**
 * Settings › OpenID Connect › provider form (new and edit).
 *
 * @var string                $identifier identifier of the stored provider, empty for a new one
 * @var array<string, mixed>  $values
 * @var array<string, string> $roles
 * @var array{type: \Sritterkh\WordPressChevalierSso\Configuration\ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}|null $preset
 */

use Sritterkh\WordPressChevalierSso\Admin\SettingsPage;
use Sritterkh\WordPressChevalierSso\Configuration\ProviderType;

defined('ABSPATH') || exit;

$chevalier_sso_text = static fn(string $field): string => is_string($values[$field] ?? null) ? $values[$field] : '';
$chevalier_sso_flag = static fn(string $field): bool => ($values[$field] ?? false) === true || ($values[$field] ?? null) === '1';
$chevalier_sso_name = static fn(string $field): string => 'provider[' . $field . ']';
$chevalier_sso_stored = static function (string $field) use ($values): void {
    if (($values[$field . '_stored'] ?? false) === true) {
        echo '<p class="description">' . esc_html__('A value is stored. Leave the field empty to keep it.', 'chevalier-sso') . '</p>';
    }
};
?>
<div class="wrap chevalier-sso-admin">
    <h1><?php $identifier === '' ? esc_html_e('Add provider', 'chevalier-sso') : esc_html_e('Edit provider', 'chevalier-sso'); ?></h1>
    <?php require __DIR__ . '/_notices.php'; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="chevalier-sso-provider-form">
        <input type="hidden" name="action" value="chevalier_sso_save_provider">
        <input type="hidden" name="original" value="<?php echo esc_attr($identifier); ?>">
        <?php wp_nonce_field('chevalier_sso_save_provider'); ?>

        <h2><?php esc_html_e('General', 'chevalier-sso'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="chevalier-sso-type"><?php esc_html_e('Product', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-type" name="<?php echo esc_attr($chevalier_sso_name('type')); ?>">
                        <?php foreach ([ProviderType::Keycloak, ProviderType::EntraId, ProviderType::Google, ProviderType::Adfs, ProviderType::Auth0, ProviderType::Generic, ProviderType::BareId] as $chevalier_sso_type) : ?>
                            <option value="<?php echo esc_attr($chevalier_sso_type->value); ?>" <?php selected($chevalier_sso_text('type'), $chevalier_sso_type->value); ?>><?php echo esc_html($chevalier_sso_type->label()); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Selects the icon; the protocol is always standard OpenID Connect.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-identifier"><?php esc_html_e('Identifier', 'chevalier-sso'); ?></label></th>
                <td>
                    <?php if ($identifier === '') : ?>
                        <input type="text" id="chevalier-sso-identifier" name="<?php echo esc_attr($chevalier_sso_name('identifier')); ?>" value="<?php echo esc_attr($chevalier_sso_text('identifier')); ?>" class="regular-text" required pattern="[a-z0-9][a-z0-9_-]{0,63}">
                        <p class="description"><?php esc_html_e('Lower-case letters, digits, "-" and "_". It is part of the redirect URI and cannot be changed later.', 'chevalier-sso'); ?></p>
                    <?php else : ?>
                        <code><?php echo esc_html($identifier); ?></code>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-title"><?php esc_html_e('Title', 'chevalier-sso'); ?></label></th>
                <td><input type="text" id="chevalier-sso-title" name="<?php echo esc_attr($chevalier_sso_name('title')); ?>" value="<?php echo esc_attr($chevalier_sso_text('title')); ?>" class="regular-text" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-button-label"><?php esc_html_e('Button label', 'chevalier-sso'); ?></label></th>
                <td><input type="text" id="chevalier-sso-button-label" name="<?php echo esc_attr($chevalier_sso_name('button_label')); ?>" value="<?php echo esc_attr($chevalier_sso_text('button_label')); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Availability', 'chevalier-sso'); ?></th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('enabled')); ?>" value="1" <?php checked($chevalier_sso_flag('enabled')); ?>> <?php esc_html_e('Active', 'chevalier-sso'); ?></label><br>
                    <label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('login_form')); ?>" value="1" <?php checked($chevalier_sso_flag('login_form')); ?>> <?php esc_html_e('Show a button on the login page', 'chevalier-sso'); ?></label><br>
                    <label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('logout_at_provider')); ?>" value="1" <?php checked($chevalier_sso_flag('logout_at_provider')); ?>> <?php esc_html_e('Logging out of WordPress also ends the session at the provider', 'chevalier-sso'); ?></label>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Connection', 'chevalier-sso'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="chevalier-sso-issuer"><?php esc_html_e('Issuer', 'chevalier-sso'); ?></label></th>
                <td>
                    <input type="url" id="chevalier-sso-issuer" name="<?php echo esc_attr($chevalier_sso_name('issuer')); ?>" value="<?php echo esc_attr($chevalier_sso_text('issuer')); ?>" class="large-text code" required placeholder="<?php echo esc_attr($preset['issuer_hint'] ?? 'https://id.example.com'); ?>">
                    <p class="description"><?php esc_html_e('The metadata is discovered from {issuer}/.well-known/openid-configuration.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-client-id"><?php esc_html_e('Client ID', 'chevalier-sso'); ?></label></th>
                <td><input type="text" id="chevalier-sso-client-id" name="<?php echo esc_attr($chevalier_sso_name('client_id')); ?>" value="<?php echo esc_attr($chevalier_sso_text('client_id')); ?>" class="regular-text code" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-method"><?php esc_html_e('Client authentication', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-method" name="<?php echo esc_attr($chevalier_sso_name('authentication_method')); ?>" data-chevalier-sso-method>
                        <?php
                        $chevalier_sso_methods = [
                            'auto' => __('Automatic (strongest supported method)', 'chevalier-sso'),
                            'private_key_jwt' => 'private_key_jwt',
                            'tls_client_auth' => 'tls_client_auth',
                            'self_signed_tls_client_auth' => 'self_signed_tls_client_auth',
                            'client_secret_jwt' => 'client_secret_jwt',
                            'client_secret_basic' => 'client_secret_basic',
                            'client_secret_post' => 'client_secret_post',
                            'none' => __('None (public client)', 'chevalier-sso'),
                        ];
foreach ($chevalier_sso_methods as $chevalier_sso_value => $chevalier_sso_label) :
    ?>
                            <option value="<?php echo esc_attr($chevalier_sso_value); ?>" <?php selected($chevalier_sso_text('authentication_method'), $chevalier_sso_value); ?>><?php echo esc_html($chevalier_sso_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr data-chevalier-sso-uses="secret">
                <th scope="row"><label for="chevalier-sso-secret"><?php esc_html_e('Client secret', 'chevalier-sso'); ?></label></th>
                <td>
                    <input type="password" id="chevalier-sso-secret" name="<?php echo esc_attr($chevalier_sso_name('client_secret')); ?>" value="" class="regular-text code" autocomplete="new-password">
                    <p class="description"><?php esc_html_e('Stored encrypted. References such as env://OIDC_CLIENT_SECRET or file:///run/secrets/oidc are stored as they are.', 'chevalier-sso'); ?></p>
                    <?php $chevalier_sso_stored('client_secret'); ?>
                </td>
            </tr>
            <tr data-chevalier-sso-uses="key">
                <th scope="row"><label for="chevalier-sso-key"><?php esc_html_e('Client private key', 'chevalier-sso'); ?></label></th>
                <td>
                    <textarea id="chevalier-sso-key" name="<?php echo esc_attr($chevalier_sso_name('client_key')); ?>" rows="4" class="large-text code" placeholder="file:///var/www/keys/wordpress-client.pem"><?php echo esc_textarea($chevalier_sso_text('client_key')); ?></textarea>
                    <p class="description"><?php esc_html_e('A file reference, or the key itself (PEM or JWK), which is stored encrypted. The public key to register is shown after saving.', 'chevalier-sso'); ?></p>
                    <?php $chevalier_sso_stored('client_key'); ?>
                </td>
            </tr>
            <tr data-chevalier-sso-uses="key">
                <th scope="row"><label for="chevalier-sso-key-passphrase"><?php esc_html_e('Key passphrase', 'chevalier-sso'); ?></label></th>
                <td>
                    <input type="password" id="chevalier-sso-key-passphrase" name="<?php echo esc_attr($chevalier_sso_name('client_key_passphrase')); ?>" value="" class="regular-text code" autocomplete="new-password">
                    <?php $chevalier_sso_stored('client_key_passphrase'); ?>
                </td>
            </tr>
            <tr data-chevalier-sso-uses="certificate">
                <th scope="row"><?php esc_html_e('Client certificate (mutual TLS)', 'chevalier-sso'); ?></th>
                <td>
                    <p><label><?php esc_html_e('Certificate file', 'chevalier-sso'); ?><br><input type="text" name="<?php echo esc_attr($chevalier_sso_name('tls_certificate')); ?>" value="<?php echo esc_attr($chevalier_sso_text('tls_certificate')); ?>" class="large-text code" placeholder="/var/www/keys/wordpress-client.crt"></label></p>
                    <p><label><?php esc_html_e('Key file', 'chevalier-sso'); ?><br><input type="text" name="<?php echo esc_attr($chevalier_sso_name('tls_key')); ?>" value="<?php echo esc_attr($chevalier_sso_text('tls_key')); ?>" class="large-text code" placeholder="/var/www/keys/wordpress-client.key"></label></p>
                    <p><label><?php esc_html_e('Key passphrase', 'chevalier-sso'); ?><br><input type="password" name="<?php echo esc_attr($chevalier_sso_name('tls_key_passphrase')); ?>" value="" class="regular-text code" autocomplete="new-password"></label></p>
                    <?php $chevalier_sso_stored('tls_key_passphrase'); ?>
                    <p class="description"><?php esc_html_e('WordPress presents the certificate to the provider (requires the cURL extension).', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-scopes"><?php esc_html_e('Scopes', 'chevalier-sso'); ?></label></th>
                <td>
                    <input type="text" id="chevalier-sso-scopes" name="<?php echo esc_attr($chevalier_sso_name('scopes')); ?>" value="<?php echo esc_attr($chevalier_sso_text('scopes')); ?>" class="regular-text code">
                    <p class="description"><?php esc_html_e('In addition to "openid", e.g. "profile email".', 'chevalier-sso'); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Security', 'chevalier-sso'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Security profiles', 'chevalier-sso'); ?></th>
                <td>
                    <fieldset>
                        <?php $chevalier_sso_profiles = ['oauth21' => __('OAuth 2.1', 'chevalier-sso'), 'fapi2-security' => __('FAPI 2.0 Security Profile (PAR, private_key_jwt or mutual TLS, sender-constrained tokens)', 'chevalier-sso'), 'legacy' => __('Legacy, for providers that cannot meet current best practice (not recommended)', 'chevalier-sso')]; ?>
                        <?php $chevalier_sso_selected = is_array($values['profiles'] ?? null) ? $values['profiles'] : []; ?>
                        <?php foreach ($chevalier_sso_profiles as $chevalier_sso_value => $chevalier_sso_label) : ?>
                            <label><input type="checkbox" name="provider[profiles][]" value="<?php echo esc_attr($chevalier_sso_value); ?>" <?php checked(in_array($chevalier_sso_value, $chevalier_sso_selected, true)); ?>> <?php echo esc_html($chevalier_sso_label); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php esc_html_e('The baseline (OAuth 2.0 Security Best Current Practice) is always active.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Pushed authorization requests', 'chevalier-sso'); ?></th>
                <td><label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('pushed_authorization_requests')); ?>" value="1" <?php checked($chevalier_sso_flag('pushed_authorization_requests')); ?>> <?php esc_html_e('Use them if the provider supports them (recommended)', 'chevalier-sso'); ?></label></td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-request-objects"><?php esc_html_e('Signed request objects', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-request-objects" name="<?php echo esc_attr($chevalier_sso_name('request_objects')); ?>" data-chevalier-sso-request-objects>
                        <option value="" <?php selected($chevalier_sso_text('request_objects'), ''); ?>><?php esc_html_e('Off', 'chevalier-sso'); ?></option>
                        <option value="value" <?php selected($chevalier_sso_text('request_objects'), 'value'); ?>><?php esc_html_e('Signed', 'chevalier-sso'); ?></option>
                        <option value="reference" <?php selected($chevalier_sso_text('request_objects'), 'reference'); ?>><?php esc_html_e('Signed, by reference', 'chevalier-sso'); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-binding"><?php esc_html_e('Sender-constrained tokens', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-binding" name="<?php echo esc_attr($chevalier_sso_name('token_binding')); ?>" data-chevalier-sso-binding>
                        <option value="" <?php selected($chevalier_sso_text('token_binding'), ''); ?>><?php esc_html_e('Off', 'chevalier-sso'); ?></option>
                        <option value="dpop_required" <?php selected($chevalier_sso_text('token_binding'), 'dpop_required'); ?>><?php esc_html_e('DPoP, required (the provider must support it)', 'chevalier-sso'); ?></option>
                        <option value="dpop_optional" <?php selected($chevalier_sso_text('token_binding'), 'dpop_optional'); ?>><?php esc_html_e('DPoP, when the provider supports it', 'chevalier-sso'); ?></option>
                        <option value="mtls" <?php selected($chevalier_sso_text('token_binding'), 'mtls'); ?>><?php esc_html_e('Mutual TLS (client certificate)', 'chevalier-sso'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('Binds the tokens to WordPress, so stolen tokens are useless.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Users', 'chevalier-sso'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="chevalier-sso-access"><?php esc_html_e('Access conditions', 'chevalier-sso'); ?></label></th>
                <td>
                    <textarea id="chevalier-sso-access" name="<?php echo esc_attr($chevalier_sso_name('access_rules')); ?>" rows="3" class="large-text code" placeholder="groups = editors"><?php echo esc_textarea($chevalier_sso_text('access_rules')); ?></textarea>
                    <p class="description"><?php esc_html_e('Only users whose claims meet these conditions may sign in; empty: every user of the provider. One condition per line: "claim = value"; "claim = *" requires the claim to be present.', 'chevalier-sso'); ?></p>
                    <label><input type="radio" name="<?php echo esc_attr($chevalier_sso_name('access_match')); ?>" value="any" <?php checked($chevalier_sso_text('access_match') !== 'all'); ?>> <?php esc_html_e('At least one condition', 'chevalier-sso'); ?></label>
                    <label><input type="radio" name="<?php echo esc_attr($chevalier_sso_name('access_match')); ?>" value="all" <?php checked($chevalier_sso_text('access_match'), 'all'); ?>> <?php esc_html_e('All conditions', 'chevalier-sso'); ?></label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-mode"><?php esc_html_e('Users', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-mode" name="<?php echo esc_attr($chevalier_sso_name('provisioning_mode')); ?>">
                        <option value="create_and_link" <?php selected($chevalier_sso_text('provisioning_mode'), 'create_and_link'); ?>><?php esc_html_e('Link existing users, create new ones', 'chevalier-sso'); ?></option>
                        <option value="create" <?php selected($chevalier_sso_text('provisioning_mode'), 'create'); ?>><?php esc_html_e('Always create new users', 'chevalier-sso'); ?></option>
                        <option value="link" <?php selected($chevalier_sso_text('provisioning_mode'), 'link'); ?>><?php esc_html_e('Only existing users', 'chevalier-sso'); ?></option>
                    </select>
                    <p><label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('link_by_verified_email')); ?>" value="1" <?php checked($chevalier_sso_flag('link_by_verified_email')); ?>> <?php esc_html_e('Link existing users by verified e-mail address', 'chevalier-sso'); ?></label></p>
                    <p class="description"><?php esc_html_e('Only enable this if the provider verifies e-mail addresses reliably: whoever controls the address there gets access to the WordPress user.', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-role"><?php esc_html_e('Role of new users', 'chevalier-sso'); ?></label></th>
                <td>
                    <select id="chevalier-sso-role" name="<?php echo esc_attr($chevalier_sso_name('default_role')); ?>">
                        <option value=""><?php esc_html_e('Default role of the site', 'chevalier-sso'); ?></option>
                        <?php wp_dropdown_roles($chevalier_sso_text('default_role')); ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-roles"><?php esc_html_e('Role mapping', 'chevalier-sso'); ?></label></th>
                <td>
                    <textarea id="chevalier-sso-roles" name="<?php echo esc_attr($chevalier_sso_name('role_mapping')); ?>" rows="3" class="large-text code" placeholder="groups = wp-editors => editor"><?php echo esc_textarea($chevalier_sso_text('role_mapping')); ?></textarea>
                    <p class="description"><?php esc_html_e('One rule per line: "claim = value => role".', 'chevalier-sso'); ?></p>
                    <label><input type="checkbox" name="<?php echo esc_attr($chevalier_sso_name('role_sync')); ?>" value="1" <?php checked($chevalier_sso_flag('role_sync')); ?>> <?php esc_html_e('Remove mapped roles the user no longer has at the provider', 'chevalier-sso'); ?></label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="chevalier-sso-claims"><?php esc_html_e('Field mapping', 'chevalier-sso'); ?></label></th>
                <td>
                    <textarea id="chevalier-sso-claims" name="<?php echo esc_attr($chevalier_sso_name('claim_mapping')); ?>" rows="4" class="large-text code" placeholder="email = email&#10;first_name = given_name&#10;last_name = family_name&#10;display_name = name"><?php echo esc_textarea($chevalier_sso_text('claim_mapping')); ?></textarea>
                    <p class="description"><?php esc_html_e('One line per field: "field = claim"; empty: e-mail address and names from the standard claims. Fields: email, first_name, last_name, display_name, nickname, url, description, locale, and user meta as "meta.<key>".', 'chevalier-sso'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Claims', 'chevalier-sso'); ?></th>
                <td>
                    <p class="description"><?php esc_html_e('Claims come from the ID token and the UserInfo response combined. A prefix takes a claim from one source: "id_token:groups", "userinfo:groups" or "access_token:roles" (access tokens issued as JWT, e.g. roles of Keycloak or Microsoft Entra ID); nested claims with dots, e.g. "access_token:realm_access.roles".', 'chevalier-sso'); ?></p>
                </td>
            </tr>
        </table>

        <?php submit_button($identifier === '' ? __('Add provider', 'chevalier-sso') : __('Save provider', 'chevalier-sso')); ?>
    </form>

    <?php if ($identifier !== '') : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="chevalier-sso-delete">
            <input type="hidden" name="action" value="chevalier_sso_delete_provider">
            <input type="hidden" name="provider" value="<?php echo esc_attr($identifier); ?>">
            <?php wp_nonce_field('chevalier_sso_delete_provider'); ?>
            <button type="submit" class="button button-link-delete" data-chevalier-sso-confirm="<?php esc_attr_e('Delete this provider? Users linked to it can no longer sign in with it.', 'chevalier-sso'); ?>"><?php esc_html_e('Delete provider', 'chevalier-sso'); ?></button>
        </form>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'chevalier-sso'); ?></a></p>
</div>
