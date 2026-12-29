<?php
/**
 * Settings › OpenID Connect › provider form (new and edit).
 *
 * @var string                $identifier identifier of the stored provider, empty for a new one
 * @var array<string, mixed>  $values
 * @var array<string, string> $roles
 * @var array{type: \Sritterkh\WordPressOidcAuthentication\Configuration\ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}|null $preset
 */

use Sritterkh\WordPressOidcAuthentication\Admin\SettingsPage;
use Sritterkh\WordPressOidcAuthentication\Configuration\ProviderType;

defined('ABSPATH') || exit;

$oidcauthentication_text = static fn(string $field): string => is_string($values[$field] ?? null) ? $values[$field] : '';
$oidcauthentication_flag = static fn(string $field): bool => ($values[$field] ?? false) === true || ($values[$field] ?? null) === '1';
$oidcauthentication_name = static fn(string $field): string => 'provider[' . $field . ']';
$oidcauthentication_stored = static function (string $field) use ($values): void {
    if (($values[$field . '_stored'] ?? false) === true) {
        echo '<p class="description">' . esc_html__('A value is stored. Leave the field empty to keep it.', 'oidcauthentication') . '</p>';
    }
};
?>
<div class="wrap oidcauthentication-admin">
    <h1><?php $identifier === '' ? esc_html_e('Add provider', 'oidcauthentication') : esc_html_e('Edit provider', 'oidcauthentication'); ?></h1>
    <?php require __DIR__ . '/_notices.php'; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="oidcauthentication-provider-form">
        <input type="hidden" name="action" value="oidcauthentication_save_provider">
        <input type="hidden" name="original" value="<?php echo esc_attr($identifier); ?>">
        <?php wp_nonce_field('oidcauthentication_save_provider'); ?>

        <h2><?php esc_html_e('General', 'oidcauthentication'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="oidcauthentication-type"><?php esc_html_e('Product', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-type" name="<?php echo esc_attr($oidcauthentication_name('type')); ?>">
                        <?php foreach ([ProviderType::Keycloak, ProviderType::EntraId, ProviderType::Google, ProviderType::Adfs, ProviderType::Auth0, ProviderType::Generic, ProviderType::BareId] as $oidcauthentication_type) : ?>
                            <option value="<?php echo esc_attr($oidcauthentication_type->value); ?>" <?php selected($oidcauthentication_text('type'), $oidcauthentication_type->value); ?>><?php echo esc_html($oidcauthentication_type->label()); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Selects the icon; the protocol is always standard OpenID Connect.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-identifier"><?php esc_html_e('Identifier', 'oidcauthentication'); ?></label></th>
                <td>
                    <?php if ($identifier === '') : ?>
                        <input type="text" id="oidcauthentication-identifier" name="<?php echo esc_attr($oidcauthentication_name('identifier')); ?>" value="<?php echo esc_attr($oidcauthentication_text('identifier')); ?>" class="regular-text" required pattern="[a-z0-9][a-z0-9_-]{0,63}">
                        <p class="description"><?php esc_html_e('Lower-case letters, digits, "-" and "_". It is part of the redirect URI and cannot be changed later.', 'oidcauthentication'); ?></p>
                    <?php else : ?>
                        <code><?php echo esc_html($identifier); ?></code>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-title"><?php esc_html_e('Title', 'oidcauthentication'); ?></label></th>
                <td><input type="text" id="oidcauthentication-title" name="<?php echo esc_attr($oidcauthentication_name('title')); ?>" value="<?php echo esc_attr($oidcauthentication_text('title')); ?>" class="regular-text" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-button-label"><?php esc_html_e('Button label', 'oidcauthentication'); ?></label></th>
                <td><input type="text" id="oidcauthentication-button-label" name="<?php echo esc_attr($oidcauthentication_name('button_label')); ?>" value="<?php echo esc_attr($oidcauthentication_text('button_label')); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Availability', 'oidcauthentication'); ?></th>
                <td>
                    <label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('enabled')); ?>" value="1" <?php checked($oidcauthentication_flag('enabled')); ?>> <?php esc_html_e('Active', 'oidcauthentication'); ?></label><br>
                    <label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('login_form')); ?>" value="1" <?php checked($oidcauthentication_flag('login_form')); ?>> <?php esc_html_e('Show a button on the login page', 'oidcauthentication'); ?></label><br>
                    <label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('logout_at_provider')); ?>" value="1" <?php checked($oidcauthentication_flag('logout_at_provider')); ?>> <?php esc_html_e('Logging out of WordPress also ends the session at the provider', 'oidcauthentication'); ?></label>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Connection', 'oidcauthentication'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="oidcauthentication-issuer"><?php esc_html_e('Issuer', 'oidcauthentication'); ?></label></th>
                <td>
                    <input type="url" id="oidcauthentication-issuer" name="<?php echo esc_attr($oidcauthentication_name('issuer')); ?>" value="<?php echo esc_attr($oidcauthentication_text('issuer')); ?>" class="large-text code" required placeholder="<?php echo esc_attr($preset['issuer_hint'] ?? 'https://id.example.com'); ?>">
                    <p class="description"><?php esc_html_e('The metadata is discovered from {issuer}/.well-known/openid-configuration.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-client-id"><?php esc_html_e('Client ID', 'oidcauthentication'); ?></label></th>
                <td><input type="text" id="oidcauthentication-client-id" name="<?php echo esc_attr($oidcauthentication_name('client_id')); ?>" value="<?php echo esc_attr($oidcauthentication_text('client_id')); ?>" class="regular-text code" required></td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-method"><?php esc_html_e('Client authentication', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-method" name="<?php echo esc_attr($oidcauthentication_name('authentication_method')); ?>" data-oidcauthentication-method>
                        <?php
                        $oidcauthentication_methods = [
                            'auto' => __('Automatic (strongest supported method)', 'oidcauthentication'),
                            'private_key_jwt' => 'private_key_jwt',
                            'tls_client_auth' => 'tls_client_auth',
                            'self_signed_tls_client_auth' => 'self_signed_tls_client_auth',
                            'client_secret_jwt' => 'client_secret_jwt',
                            'client_secret_basic' => 'client_secret_basic',
                            'client_secret_post' => 'client_secret_post',
                            'none' => __('None (public client)', 'oidcauthentication'),
                        ];
foreach ($oidcauthentication_methods as $oidcauthentication_value => $oidcauthentication_label) :
    ?>
                            <option value="<?php echo esc_attr($oidcauthentication_value); ?>" <?php selected($oidcauthentication_text('authentication_method'), $oidcauthentication_value); ?>><?php echo esc_html($oidcauthentication_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr data-oidcauthentication-uses="secret">
                <th scope="row"><label for="oidcauthentication-secret"><?php esc_html_e('Client secret', 'oidcauthentication'); ?></label></th>
                <td>
                    <input type="password" id="oidcauthentication-secret" name="<?php echo esc_attr($oidcauthentication_name('client_secret')); ?>" value="" class="regular-text code" autocomplete="new-password">
                    <p class="description"><?php esc_html_e('Stored encrypted. References such as env://OIDC_CLIENT_SECRET or file:///run/secrets/oidc are stored as they are.', 'oidcauthentication'); ?></p>
                    <?php $oidcauthentication_stored('client_secret'); ?>
                </td>
            </tr>
            <tr data-oidcauthentication-uses="key">
                <th scope="row"><label for="oidcauthentication-key"><?php esc_html_e('Client private key', 'oidcauthentication'); ?></label></th>
                <td>
                    <textarea id="oidcauthentication-key" name="<?php echo esc_attr($oidcauthentication_name('client_key')); ?>" rows="4" class="large-text code" placeholder="file:///var/www/keys/wordpress-client.pem"><?php echo esc_textarea($oidcauthentication_text('client_key')); ?></textarea>
                    <p class="description"><?php esc_html_e('A file reference, or the key itself (PEM or JWK), which is stored encrypted. The public key to register is shown after saving.', 'oidcauthentication'); ?></p>
                    <?php $oidcauthentication_stored('client_key'); ?>
                </td>
            </tr>
            <tr data-oidcauthentication-uses="key">
                <th scope="row"><label for="oidcauthentication-key-passphrase"><?php esc_html_e('Key passphrase', 'oidcauthentication'); ?></label></th>
                <td>
                    <input type="password" id="oidcauthentication-key-passphrase" name="<?php echo esc_attr($oidcauthentication_name('client_key_passphrase')); ?>" value="" class="regular-text code" autocomplete="new-password">
                    <?php $oidcauthentication_stored('client_key_passphrase'); ?>
                </td>
            </tr>
            <tr data-oidcauthentication-uses="certificate">
                <th scope="row"><?php esc_html_e('Client certificate (mutual TLS)', 'oidcauthentication'); ?></th>
                <td>
                    <p><label><?php esc_html_e('Certificate file', 'oidcauthentication'); ?><br><input type="text" name="<?php echo esc_attr($oidcauthentication_name('tls_certificate')); ?>" value="<?php echo esc_attr($oidcauthentication_text('tls_certificate')); ?>" class="large-text code" placeholder="/var/www/keys/wordpress-client.crt"></label></p>
                    <p><label><?php esc_html_e('Key file', 'oidcauthentication'); ?><br><input type="text" name="<?php echo esc_attr($oidcauthentication_name('tls_key')); ?>" value="<?php echo esc_attr($oidcauthentication_text('tls_key')); ?>" class="large-text code" placeholder="/var/www/keys/wordpress-client.key"></label></p>
                    <p><label><?php esc_html_e('Key passphrase', 'oidcauthentication'); ?><br><input type="password" name="<?php echo esc_attr($oidcauthentication_name('tls_key_passphrase')); ?>" value="" class="regular-text code" autocomplete="new-password"></label></p>
                    <?php $oidcauthentication_stored('tls_key_passphrase'); ?>
                    <p class="description"><?php esc_html_e('WordPress presents the certificate to the provider (requires the cURL extension).', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-scopes"><?php esc_html_e('Scopes', 'oidcauthentication'); ?></label></th>
                <td>
                    <input type="text" id="oidcauthentication-scopes" name="<?php echo esc_attr($oidcauthentication_name('scopes')); ?>" value="<?php echo esc_attr($oidcauthentication_text('scopes')); ?>" class="regular-text code">
                    <p class="description"><?php esc_html_e('In addition to "openid", e.g. "profile email".', 'oidcauthentication'); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Security', 'oidcauthentication'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Security profiles', 'oidcauthentication'); ?></th>
                <td>
                    <fieldset>
                        <?php $oidcauthentication_profiles = ['oauth21' => __('OAuth 2.1', 'oidcauthentication'), 'fapi2-security' => __('FAPI 2.0 Security Profile (PAR, private_key_jwt or mutual TLS, sender-constrained tokens)', 'oidcauthentication'), 'legacy' => __('Legacy, for providers that cannot meet current best practice (not recommended)', 'oidcauthentication')]; ?>
                        <?php $oidcauthentication_selected = is_array($values['profiles'] ?? null) ? $values['profiles'] : []; ?>
                        <?php foreach ($oidcauthentication_profiles as $oidcauthentication_value => $oidcauthentication_label) : ?>
                            <label><input type="checkbox" name="provider[profiles][]" value="<?php echo esc_attr($oidcauthentication_value); ?>" <?php checked(in_array($oidcauthentication_value, $oidcauthentication_selected, true)); ?>> <?php echo esc_html($oidcauthentication_label); ?></label><br>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php esc_html_e('The baseline (OAuth 2.0 Security Best Current Practice) is always active.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Pushed authorization requests', 'oidcauthentication'); ?></th>
                <td><label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('pushed_authorization_requests')); ?>" value="1" <?php checked($oidcauthentication_flag('pushed_authorization_requests')); ?>> <?php esc_html_e('Use them if the provider supports them (recommended)', 'oidcauthentication'); ?></label></td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-request-objects"><?php esc_html_e('Signed request objects', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-request-objects" name="<?php echo esc_attr($oidcauthentication_name('request_objects')); ?>" data-oidcauthentication-request-objects>
                        <option value="" <?php selected($oidcauthentication_text('request_objects'), ''); ?>><?php esc_html_e('Off', 'oidcauthentication'); ?></option>
                        <option value="value" <?php selected($oidcauthentication_text('request_objects'), 'value'); ?>><?php esc_html_e('Signed', 'oidcauthentication'); ?></option>
                        <option value="reference" <?php selected($oidcauthentication_text('request_objects'), 'reference'); ?>><?php esc_html_e('Signed, by reference', 'oidcauthentication'); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-binding"><?php esc_html_e('Sender-constrained tokens', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-binding" name="<?php echo esc_attr($oidcauthentication_name('token_binding')); ?>" data-oidcauthentication-binding>
                        <option value="" <?php selected($oidcauthentication_text('token_binding'), ''); ?>><?php esc_html_e('Off', 'oidcauthentication'); ?></option>
                        <option value="dpop_required" <?php selected($oidcauthentication_text('token_binding'), 'dpop_required'); ?>><?php esc_html_e('DPoP, required (the provider must support it)', 'oidcauthentication'); ?></option>
                        <option value="dpop_optional" <?php selected($oidcauthentication_text('token_binding'), 'dpop_optional'); ?>><?php esc_html_e('DPoP, when the provider supports it', 'oidcauthentication'); ?></option>
                        <option value="mtls" <?php selected($oidcauthentication_text('token_binding'), 'mtls'); ?>><?php esc_html_e('Mutual TLS (client certificate)', 'oidcauthentication'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('Binds the tokens to WordPress, so stolen tokens are useless.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Users', 'oidcauthentication'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="oidcauthentication-access"><?php esc_html_e('Access conditions', 'oidcauthentication'); ?></label></th>
                <td>
                    <textarea id="oidcauthentication-access" name="<?php echo esc_attr($oidcauthentication_name('access_rules')); ?>" rows="3" class="large-text code" placeholder="groups = editors"><?php echo esc_textarea($oidcauthentication_text('access_rules')); ?></textarea>
                    <p class="description"><?php esc_html_e('Only users whose claims meet these conditions may sign in; empty: every user of the provider. One condition per line: "claim = value"; "claim = *" requires the claim to be present.', 'oidcauthentication'); ?></p>
                    <label><input type="radio" name="<?php echo esc_attr($oidcauthentication_name('access_match')); ?>" value="any" <?php checked($oidcauthentication_text('access_match') !== 'all'); ?>> <?php esc_html_e('At least one condition', 'oidcauthentication'); ?></label>
                    <label><input type="radio" name="<?php echo esc_attr($oidcauthentication_name('access_match')); ?>" value="all" <?php checked($oidcauthentication_text('access_match'), 'all'); ?>> <?php esc_html_e('All conditions', 'oidcauthentication'); ?></label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-mode"><?php esc_html_e('Users', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-mode" name="<?php echo esc_attr($oidcauthentication_name('provisioning_mode')); ?>">
                        <option value="create_and_link" <?php selected($oidcauthentication_text('provisioning_mode'), 'create_and_link'); ?>><?php esc_html_e('Link existing users, create new ones', 'oidcauthentication'); ?></option>
                        <option value="create" <?php selected($oidcauthentication_text('provisioning_mode'), 'create'); ?>><?php esc_html_e('Always create new users', 'oidcauthentication'); ?></option>
                        <option value="link" <?php selected($oidcauthentication_text('provisioning_mode'), 'link'); ?>><?php esc_html_e('Only existing users', 'oidcauthentication'); ?></option>
                    </select>
                    <p><label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('link_by_verified_email')); ?>" value="1" <?php checked($oidcauthentication_flag('link_by_verified_email')); ?>> <?php esc_html_e('Link existing users by verified e-mail address', 'oidcauthentication'); ?></label></p>
                    <p class="description"><?php esc_html_e('Only enable this if the provider verifies e-mail addresses reliably: whoever controls the address there gets access to the WordPress user.', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-role"><?php esc_html_e('Role of new users', 'oidcauthentication'); ?></label></th>
                <td>
                    <select id="oidcauthentication-role" name="<?php echo esc_attr($oidcauthentication_name('default_role')); ?>">
                        <option value=""><?php esc_html_e('Default role of the site', 'oidcauthentication'); ?></option>
                        <?php wp_dropdown_roles($oidcauthentication_text('default_role')); ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-roles"><?php esc_html_e('Role mapping', 'oidcauthentication'); ?></label></th>
                <td>
                    <textarea id="oidcauthentication-roles" name="<?php echo esc_attr($oidcauthentication_name('role_mapping')); ?>" rows="3" class="large-text code" placeholder="groups = wp-editors => editor"><?php echo esc_textarea($oidcauthentication_text('role_mapping')); ?></textarea>
                    <p class="description"><?php esc_html_e('One rule per line: "claim = value => role".', 'oidcauthentication'); ?></p>
                    <label><input type="checkbox" name="<?php echo esc_attr($oidcauthentication_name('role_sync')); ?>" value="1" <?php checked($oidcauthentication_flag('role_sync')); ?>> <?php esc_html_e('Remove mapped roles the user no longer has at the provider', 'oidcauthentication'); ?></label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="oidcauthentication-claims"><?php esc_html_e('Field mapping', 'oidcauthentication'); ?></label></th>
                <td>
                    <textarea id="oidcauthentication-claims" name="<?php echo esc_attr($oidcauthentication_name('claim_mapping')); ?>" rows="4" class="large-text code" placeholder="email = email&#10;first_name = given_name&#10;last_name = family_name&#10;display_name = name"><?php echo esc_textarea($oidcauthentication_text('claim_mapping')); ?></textarea>
                    <p class="description"><?php esc_html_e('One line per field: "field = claim"; empty: e-mail address and names from the standard claims. Fields: email, first_name, last_name, display_name, nickname, url, description, locale, and user meta as "meta.<key>".', 'oidcauthentication'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Claims', 'oidcauthentication'); ?></th>
                <td>
                    <p class="description"><?php esc_html_e('Claims come from the ID token and the UserInfo response combined. A prefix takes a claim from one source: "id_token:groups", "userinfo:groups" or "access_token:roles" (access tokens issued as JWT, e.g. roles of Keycloak or Microsoft Entra ID); nested claims with dots, e.g. "access_token:realm_access.roles".', 'oidcauthentication'); ?></p>
                </td>
            </tr>
        </table>

        <?php submit_button($identifier === '' ? __('Add provider', 'oidcauthentication') : __('Save provider', 'oidcauthentication')); ?>
    </form>

    <?php if ($identifier !== '') : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="oidcauthentication-delete">
            <input type="hidden" name="action" value="oidcauthentication_delete_provider">
            <input type="hidden" name="provider" value="<?php echo esc_attr($identifier); ?>">
            <?php wp_nonce_field('oidcauthentication_delete_provider'); ?>
            <button type="submit" class="button button-link-delete" data-oidcauthentication-confirm="<?php esc_attr_e('Delete this provider? Users linked to it can no longer sign in with it.', 'oidcauthentication'); ?>"><?php esc_html_e('Delete provider', 'oidcauthentication'); ?></button>
        </form>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'oidcauthentication'); ?></a></p>
</div>
