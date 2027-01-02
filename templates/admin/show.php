<?php
/**
 * Settings › OpenID Connect › provider: URLs to register, connection test and security assessment.
 *
 * @var \Sritterkh\WordPressChevalierSso\Configuration\Provider $provider
 * @var array<string, string>                                         $urls
 * @var array{ok: bool, error: string|null, grade: string|null, score: int|null, severity: string|null, negotiated: array<string, mixed>|null, findings: list<array{rating: string, severity: string, message: string, recommendation: string|null, reference: string|null}>, endpoints: array<string, string|null>, jwks: string|null} $assessment
 * @var string $assetsUrl
 */

use Sritterkh\WordPressChevalierSso\Admin\SettingsPage;

defined('ABSPATH') || exit;

$chevalier_sso_negotiated = $assessment['negotiated'] ?? [];
$chevalier_sso_yes = static fn(mixed $value): string => $value === true ? '✓' : '–';
?>
<div class="wrap chevalier-sso-admin">
    <h1 class="wp-heading-inline">
        <img src="<?php echo esc_url($assetsUrl . 'icons/' . $provider->type->icon()); ?>" alt="" width="28" height="28" class="chevalier-sso-icon">
        <?php echo esc_html($provider->title); ?>
    </h1>
    <?php if (!$provider->isReadOnly()) : ?>
        <a href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'provider' => $provider->identifier])); ?>" class="page-title-action"><?php esc_html_e('Edit', 'chevalier-sso'); ?></a>
    <?php endif; ?>
    <hr class="wp-header-end">
    <?php require __DIR__ . '/_notices.php'; ?>
    <?php if ($provider->isReadOnly()) : ?>
        <div class="notice notice-info inline"><p><?php esc_html_e('This provider is defined in code and cannot be edited here.', 'chevalier-sso'); ?></p></div>
    <?php endif; ?>

    <h2><?php esc_html_e('URLs to register at the provider', 'chevalier-sso'); ?></h2>
    <p><?php esc_html_e('Register the redirect URI for the client at the provider; for logout also the post-logout redirect URI and the back-channel or front-channel logout URI, depending on what the provider supports.', 'chevalier-sso'); ?></p>
    <table class="widefat striped chevalier-sso-urls" id="chevalier-sso-urls">
        <tbody>
            <?php foreach ($urls as $chevalier_sso_kind => $chevalier_sso_url) : ?>
                <tr><th scope="row"><code><?php echo esc_html($chevalier_sso_kind); ?></code></th><td><input type="text" readonly class="large-text code" value="<?php echo esc_attr($chevalier_sso_url); ?>" onclick="this.select()"></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Connection and security', 'chevalier-sso'); ?></h2>
    <?php if (!$assessment['ok']) : ?>
        <div class="notice notice-error inline" id="chevalier-sso-connection-error"><p><strong><?php esc_html_e('The provider cannot be used:', 'chevalier-sso'); ?></strong> <?php echo esc_html((string) $assessment['error']); ?></p></div>
    <?php else : ?>
        <p>
            <span class="chevalier-sso-badge chevalier-sso-badge--success"><?php esc_html_e('Connected: the provider metadata is valid.', 'chevalier-sso'); ?></span>
            <span class="chevalier-sso-grade chevalier-sso-grade--<?php echo esc_attr((string) $assessment['severity']); ?>" id="chevalier-sso-grade">
                <?php
                /* translators: 1: grade (A to F), 2: score from 0 to 100 */
                echo esc_html(sprintf(__('Grade %1$s (%2$d of 100 points)', 'chevalier-sso'), (string) $assessment['grade'], (int) $assessment['score']));
        ?>
            </span>
        </p>

        <h3><?php esc_html_e('Negotiated configuration', 'chevalier-sso'); ?></h3>
        <table class="widefat striped">
            <tbody>
                <tr><th scope="row"><?php esc_html_e('Client authentication', 'chevalier-sso'); ?></th><td><code><?php echo esc_html(is_string($chevalier_sso_negotiated['client_authentication_method'] ?? null) ? $chevalier_sso_negotiated['client_authentication_method'] : ''); ?></code></td></tr>
                <tr><th scope="row"><?php esc_html_e('Pushed authorization requests (PAR)', 'chevalier-sso'); ?></th><td><?php echo esc_html($chevalier_sso_yes($chevalier_sso_negotiated['pushed_authorization_requests'] ?? null)); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('PKCE', 'chevalier-sso'); ?></th><td><code><?php echo esc_html(is_string($chevalier_sso_negotiated['pkce_method'] ?? null) ? $chevalier_sso_negotiated['pkce_method'] : '–'); ?></code></td></tr>
                <tr><th scope="row"><?php esc_html_e('Issuer identification (RFC 9207)', 'chevalier-sso'); ?></th><td><?php echo esc_html($chevalier_sso_yes($chevalier_sso_negotiated['issuer_parameter_required'] ?? null)); ?></td></tr>
            </tbody>
        </table>

        <h3><?php esc_html_e('Findings', 'chevalier-sso'); ?></h3>
        <table class="widefat striped" id="chevalier-sso-findings">
            <tbody>
                <?php foreach ($assessment['findings'] as $chevalier_sso_finding) : ?>
                    <tr>
                        <td class="chevalier-sso-rating"><span class="chevalier-sso-badge chevalier-sso-badge--<?php echo esc_attr($chevalier_sso_finding['severity']); ?>"><?php echo esc_html($chevalier_sso_finding['rating']); ?></span></td>
                        <td>
                            <?php echo esc_html($chevalier_sso_finding['message']); ?>
                            <?php if ($chevalier_sso_finding['recommendation'] !== null) : ?>
                                <br><span class="description"><?php echo esc_html($chevalier_sso_finding['recommendation']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html((string) $chevalier_sso_finding['reference']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($assessment['jwks'] !== null) : ?>
            <h3><?php esc_html_e('Public client keys', 'chevalier-sso'); ?></h3>
            <p><?php esc_html_e('Register these keys (JWK Set) for the client at the provider:', 'chevalier-sso'); ?></p>
            <textarea readonly rows="8" class="large-text code"><?php echo esc_textarea($assessment['jwks']); ?></textarea>
        <?php endif; ?>

        <h3><?php esc_html_e('Endpoints', 'chevalier-sso'); ?></h3>
        <table class="widefat striped">
            <tbody>
                <?php foreach (array_filter($assessment['endpoints'], is_string(...)) as $chevalier_sso_name => $chevalier_sso_endpoint) : ?>
                    <tr><th scope="row"><?php echo esc_html($chevalier_sso_name); ?></th><td><code><?php echo esc_html((string) $chevalier_sso_endpoint); ?></code></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'chevalier-sso'); ?></a></p>
</div>
