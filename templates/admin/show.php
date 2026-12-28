<?php
/**
 * Settings › OpenID Connect › provider: URLs to register, connection test and security assessment.
 *
 * @var \Sritterkh\WordPressOidcAuthentication\Configuration\Provider $provider
 * @var array<string, string>                                         $urls
 * @var array{ok: bool, error: string|null, grade: string|null, score: int|null, severity: string|null, negotiated: array<string, mixed>|null, findings: list<array{rating: string, severity: string, message: string, recommendation: string|null, reference: string|null}>, endpoints: array<string, string|null>, jwks: string|null} $assessment
 * @var string $assetsUrl
 */

use Sritterkh\WordPressOidcAuthentication\Admin\SettingsPage;

defined('ABSPATH') || exit;

$oidcauthentication_negotiated = $assessment['negotiated'] ?? [];
$oidcauthentication_yes = static fn(mixed $value): string => $value === true ? '✓' : '–';
?>
<div class="wrap oidcauthentication-admin">
    <h1 class="wp-heading-inline">
        <img src="<?php echo esc_url($assetsUrl . 'icons/' . $provider->type->icon()); ?>" alt="" width="28" height="28" class="oidcauthentication-icon">
        <?php echo esc_html($provider->title); ?>
    </h1>
    <?php if (!$provider->isReadOnly()) : ?>
        <a href="<?php echo esc_url(SettingsPage::url(['view' => 'edit', 'provider' => $provider->identifier])); ?>" class="page-title-action"><?php esc_html_e('Edit', 'oidcauthentication'); ?></a>
    <?php endif; ?>
    <hr class="wp-header-end">
    <?php require __DIR__ . '/_notices.php'; ?>
    <?php if ($provider->isReadOnly()) : ?>
        <div class="notice notice-info inline"><p><?php esc_html_e('This provider is defined in code and cannot be edited here.', 'oidcauthentication'); ?></p></div>
    <?php endif; ?>

    <h2><?php esc_html_e('URLs to register at the provider', 'oidcauthentication'); ?></h2>
    <p><?php esc_html_e('Register the redirect URI for the client at the provider; for logout also the post-logout redirect URI and the back-channel or front-channel logout URI, depending on what the provider supports.', 'oidcauthentication'); ?></p>
    <table class="widefat striped oidcauthentication-urls" id="oidcauthentication-urls">
        <tbody>
            <?php foreach ($urls as $oidcauthentication_kind => $oidcauthentication_url) : ?>
                <tr><th scope="row"><code><?php echo esc_html($oidcauthentication_kind); ?></code></th><td><input type="text" readonly class="large-text code" value="<?php echo esc_attr($oidcauthentication_url); ?>" onclick="this.select()"></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Connection and security', 'oidcauthentication'); ?></h2>
    <?php if (!$assessment['ok']) : ?>
        <div class="notice notice-error inline" id="oidcauthentication-connection-error"><p><strong><?php esc_html_e('The provider cannot be used:', 'oidcauthentication'); ?></strong> <?php echo esc_html((string) $assessment['error']); ?></p></div>
    <?php else : ?>
        <p>
            <span class="oidcauthentication-badge oidcauthentication-badge--success"><?php esc_html_e('Connected: the provider metadata is valid.', 'oidcauthentication'); ?></span>
            <span class="oidcauthentication-grade oidcauthentication-grade--<?php echo esc_attr((string) $assessment['severity']); ?>" id="oidcauthentication-grade">
                <?php
                /* translators: 1: grade (A to F), 2: score from 0 to 100 */
                echo esc_html(sprintf(__('Grade %1$s (%2$d of 100 points)', 'oidcauthentication'), (string) $assessment['grade'], (int) $assessment['score']));
        ?>
            </span>
        </p>

        <h3><?php esc_html_e('Negotiated configuration', 'oidcauthentication'); ?></h3>
        <table class="widefat striped">
            <tbody>
                <tr><th scope="row"><?php esc_html_e('Client authentication', 'oidcauthentication'); ?></th><td><code><?php echo esc_html(is_string($oidcauthentication_negotiated['client_authentication_method'] ?? null) ? $oidcauthentication_negotiated['client_authentication_method'] : ''); ?></code></td></tr>
                <tr><th scope="row"><?php esc_html_e('Pushed authorization requests (PAR)', 'oidcauthentication'); ?></th><td><?php echo esc_html($oidcauthentication_yes($oidcauthentication_negotiated['pushed_authorization_requests'] ?? null)); ?></td></tr>
                <tr><th scope="row"><?php esc_html_e('PKCE', 'oidcauthentication'); ?></th><td><code><?php echo esc_html(is_string($oidcauthentication_negotiated['pkce_method'] ?? null) ? $oidcauthentication_negotiated['pkce_method'] : '–'); ?></code></td></tr>
                <tr><th scope="row"><?php esc_html_e('Issuer identification (RFC 9207)', 'oidcauthentication'); ?></th><td><?php echo esc_html($oidcauthentication_yes($oidcauthentication_negotiated['issuer_parameter_required'] ?? null)); ?></td></tr>
            </tbody>
        </table>

        <h3><?php esc_html_e('Findings', 'oidcauthentication'); ?></h3>
        <table class="widefat striped" id="oidcauthentication-findings">
            <tbody>
                <?php foreach ($assessment['findings'] as $oidcauthentication_finding) : ?>
                    <tr>
                        <td class="oidcauthentication-rating"><span class="oidcauthentication-badge oidcauthentication-badge--<?php echo esc_attr($oidcauthentication_finding['severity']); ?>"><?php echo esc_html($oidcauthentication_finding['rating']); ?></span></td>
                        <td>
                            <?php echo esc_html($oidcauthentication_finding['message']); ?>
                            <?php if ($oidcauthentication_finding['recommendation'] !== null) : ?>
                                <br><span class="description"><?php echo esc_html($oidcauthentication_finding['recommendation']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html((string) $oidcauthentication_finding['reference']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($assessment['jwks'] !== null) : ?>
            <h3><?php esc_html_e('Public client keys', 'oidcauthentication'); ?></h3>
            <p><?php esc_html_e('Register these keys (JWK Set) for the client at the provider:', 'oidcauthentication'); ?></p>
            <textarea readonly rows="8" class="large-text code"><?php echo esc_textarea($assessment['jwks']); ?></textarea>
        <?php endif; ?>

        <h3><?php esc_html_e('Endpoints', 'oidcauthentication'); ?></h3>
        <table class="widefat striped">
            <tbody>
                <?php foreach (array_filter($assessment['endpoints'], is_string(...)) as $oidcauthentication_name => $oidcauthentication_endpoint) : ?>
                    <tr><th scope="row"><?php echo esc_html($oidcauthentication_name); ?></th><td><code><?php echo esc_html((string) $oidcauthentication_endpoint); ?></code></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p><a href="<?php echo esc_url(SettingsPage::url()); ?>">&larr; <?php esc_html_e('Back to the providers', 'oidcauthentication'); ?></a></p>
</div>
