<?php
/**
 * Notices after an action of the settings page.
 *
 * @var string      $notice
 * @var string|null $error
 */

defined('ABSPATH') || exit;

$oidcauthentication_messages = [
    'saved' => __('The provider was saved.', 'oidcauthentication'),
    'deleted' => __('The provider was deleted.', 'oidcauthentication'),
    'settings' => __('The settings were saved.', 'oidcauthentication'),
];
?>
<?php if (isset($oidcauthentication_messages[$notice])) : ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html($oidcauthentication_messages[$notice]); ?></p></div>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <div class="notice notice-error"><p><strong><?php esc_html_e('The provider was not saved:', 'oidcauthentication'); ?></strong> <?php echo esc_html($error); ?></p></div>
<?php endif; ?>
