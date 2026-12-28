<?php

/**
 * Installs WordPress on SQLite into a temporary directory and loads the plugin as must-use plugin.
 *
 * Works in the monorepository and in the split repository (vendor directory of the package).
 */

declare(strict_types=1);

$autoload = array_find([__DIR__ . '/../../vendor/autoload.php', __DIR__ . '/../../../../vendor/autoload.php'], static fn(string $file): bool => is_file($file))
    ?? throw new RuntimeException('Run "composer install" first.');
require $autoload;

$vendor = dirname($autoload);
$wordpress = $vendor . '/roots/wordpress-no-content/';
$sqlite = $vendor . '/wordpress/sqlite-database-integration';
$plugin = dirname(__DIR__, 2);
// OIDCAUTHENTICATION_PLUGIN_DIR runs the tests against an unpacked release archive: its scoped autoloader is prepended,
// so the plugin classes come from the archive.
$release = getenv('OIDCAUTHENTICATION_PLUGIN_DIR');
if (is_string($release) && $release !== '') {
    $plugin = realpath($release);
    if ($plugin === false) {
        throw new RuntimeException('The release directory does not exist: ' . $release);
    }
    require $plugin . '/vendor/autoload.php';
}

$directory = sys_get_temp_dir() . '/oidcauthentication-wordpress-' . getmypid();
@mkdir($directory . '/content/mu-plugins', 0o777, true);
file_put_contents($directory . '/content/db.php', strtr((string) file_get_contents($sqlite . '/db.copy'), [
    '{SQLITE_IMPLEMENTATION_FOLDER_PATH}' => $sqlite,
    '{SQLITE_PLUGIN}' => 'sqlite-database-integration/load.php',
]));
file_put_contents($directory . '/content/mu-plugins/oidcauthentication.php', "<?php\nrequire " . var_export($plugin . '/oidcauthentication.php', true) . ";\n");
register_shutdown_function(static function () use ($directory): void {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file instanceof SplFileInfo) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
    }
    rmdir($directory);
});

define('ABSPATH', $wordpress);
define('WP_CONTENT_DIR', $directory . '/content');
define('WP_PLUGIN_DIR', dirname($plugin));
define('DB_PATH', $directory . '/database.sqlite');
define('DB_NAME', 'wordpress');
define('DB_USER', '');
define('DB_PASSWORD', '');
define('DB_HOST', 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $name) {
    define($name, hash('sha256', $name . $directory));
}
define('WP_HOME', 'https://example.org');
define('WP_SITEURL', 'https://example.org');
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', false);
define('WP_INSTALLING', true);
define('DISABLE_WP_CRON', true);
define('WP_DEFAULT_THEME', 'none');

$table_prefix = 'wp_';
$_SERVER['HTTP_HOST'] = 'example.org';
$_SERVER['SERVER_NAME'] = 'example.org';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

$GLOBALS['wp_filter'] = [
    // WordPress complains about the missing theme directory of the no-content package.
    'doing_it_wrong_trigger_error' => [10 => [['function' => static fn(bool $trigger, string $function): bool => $function !== 'wp_is_block_theme' && $trigger, 'accepted_args' => 2]]],
    // Cookies cannot be sent from the command line; tests read them from the actions instead.
    'send_auth_cookies' => [10 => [['function' => '__return_false', 'accepted_args' => 0]]],
];

require ABSPATH . 'wp-settings.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

wp_install('Integration tests', 'admin', 'admin@example.org', true, '', wp_generate_password());
