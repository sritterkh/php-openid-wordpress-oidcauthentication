<?php
/**
 * Notices after an action of the settings page.
 *
 * @var string      $notice
 * @var string|null $error
 */

defined('ABSPATH') || exit;

$chevalier_sso_messages = [
    'saved' => __('The provider was saved.', 'chevalier-sso'),
    'deleted' => __('The provider was deleted.', 'chevalier-sso'),
    'settings' => __('The settings were saved.', 'chevalier-sso'),
];
?>
<?php if (isset($chevalier_sso_messages[$notice])) : ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html($chevalier_sso_messages[$notice]); ?></p></div>
<?php endif; ?>
<?php if ($error !== null) : ?>
    <div class="notice notice-error"><p><strong><?php esc_html_e('The provider was not saved:', 'chevalier-sso'); ?></strong> <?php echo esc_html($error); ?></p></div>
<?php endif; ?>
