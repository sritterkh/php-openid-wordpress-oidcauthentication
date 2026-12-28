<?php
/**
 * Settings › OpenID Connect › Add provider: the presets.
 *
 * @var list<array{type: \Sritterkh\WordPressOidcAuthentication\Configuration\ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}> $presets
 * @var string $assetsUrl
 */

use Sritterkh\WordPressOidcAuthentication\Admin\ProviderPresets;
use Sritterkh\WordPressOidcAuthentication\Admin\SettingsPage;

defined('ABSPATH') || exit;
?>
<div class="wrap oidcauthentication-admin">
    <h1><?php esc_html_e('Add provider', 'oidcauthentication'); ?></h1>
    <p><?php esc_html_e('Choose a preset. The form is filled with secure defaults; the best options are negotiated from the provider\'s metadata automatically.', 'oidcauthentication'); ?></p>
    <div class="oidcauthentication-presets" id="oidcauthentication-presets">
        <?php foreach ($presets as $oidcauthentication_preset) : ?>
            <div class="oidcauthentication-preset" data-oidcauthentication-preset="<?php echo esc_attr($oidcauthentication_preset['type']->value); ?>">
                <h2><img src="<?php echo esc_url($assetsUrl . 'icons/' . $oidcauthentication_preset['type']->icon()); ?>" alt="" width="28" height="28"> <?php echo esc_html($oidcauthentication_preset['type']->label()); ?></h2>
                <p><?php echo esc_html(ProviderPresets::description($oidcauthentication_preset['type'])); ?></p>
                <p class="description"><?php esc_html_e('Issuer:', 'oidcauthentication'); ?> <code><?php echo esc_html($oidcauthentication_preset['issuer_hint']); ?></code></p>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'type' => $oidcauthentication_preset['type']->value])); ?>"><?php esc_html_e('Use preset', 'oidcauthentication'); ?></a>
                    <a class="button-link" href="<?php echo esc_url($oidcauthentication_preset['documentation']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Documentation', 'oidcauthentication'); ?></a>
                </p>
            </div>
        <?php endforeach; ?>
    </div>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'oidcauthentication'); ?></a></p>
</div>
