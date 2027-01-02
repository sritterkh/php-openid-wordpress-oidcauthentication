<?php
/**
 * Settings › OpenID Connect › Add provider: the presets.
 *
 * @var list<array{type: \Sritterkh\WordPressChevalierSso\Configuration\ProviderType, identifier: string, button_label: string, issuer: string, issuer_hint: string, documentation: string}> $presets
 * @var string $assetsUrl
 */

use Sritterkh\WordPressChevalierSso\Admin\ProviderPresets;
use Sritterkh\WordPressChevalierSso\Admin\SettingsPage;

defined('ABSPATH') || exit;
?>
<div class="wrap chevalier-sso-admin">
    <h1><?php esc_html_e('Add provider', 'chevalier-sso'); ?></h1>
    <p><?php esc_html_e('Choose a preset. The form is filled with secure defaults; the best options are negotiated from the provider\'s metadata automatically.', 'chevalier-sso'); ?></p>
    <div class="chevalier-sso-presets" id="chevalier-sso-presets">
        <?php foreach ($presets as $chevalier_sso_preset) : ?>
            <div class="chevalier-sso-preset" data-chevalier-sso-preset="<?php echo esc_attr($chevalier_sso_preset['type']->value); ?>">
                <h2><img src="<?php echo esc_url($assetsUrl . 'icons/' . $chevalier_sso_preset['type']->icon()); ?>" alt="" width="28" height="28"> <?php echo esc_html($chevalier_sso_preset['type']->label()); ?></h2>
                <p><?php echo esc_html(ProviderPresets::description($chevalier_sso_preset['type'])); ?></p>
                <p class="description"><?php esc_html_e('Issuer:', 'chevalier-sso'); ?> <code><?php echo esc_html($chevalier_sso_preset['issuer_hint']); ?></code></p>
                <p>
                    <a class="button button-primary" href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'type' => $chevalier_sso_preset['type']->value])); ?>"><?php esc_html_e('Use preset', 'chevalier-sso'); ?></a>
                    <a class="button-link" href="<?php echo esc_url($chevalier_sso_preset['documentation']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Documentation', 'chevalier-sso'); ?></a>
                </p>
            </div>
        <?php endforeach; ?>
    </div>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'chevalier-sso'); ?></a></p>
</div>
