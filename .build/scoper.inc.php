<?php

/**
 * PHP-Scoper configuration of the release archive: the dependencies are moved into the namespace
 * OidcAuthenticationVendor, so other plugins can use other versions of them. The plugin's own namespace and the
 * symbols of WordPress stay as they are.
 */

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

$excludes = static function (string $kind): array {
    $file = __DIR__ . '/tools/vendor/sniccowp/php-scoper-wordpress-excludes/generated/exclude-wordpress-' . $kind . '.json';
    $symbols = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);

    return is_array($symbols) ? array_values(array_filter($symbols, is_string(...))) : [];
};

return [
    'prefix' => 'OidcAuthenticationVendor',
    'finders' => [
        Finder::create()->files()->in(['src', 'templates'])->name('*.php'),
        Finder::create()->files()->in('vendor')->ignoreVCS(true)
            ->notPath('#^bin/#')
            ->notName(['*.md', 'phpunit.xml*', 'Makefile', '.editorconfig', 'psalm.xml', 'phpstan*.neon*', 'infection.json*'])
            ->exclude(['doc', 'docs', 'test', 'tests', 'Tests']),
        Finder::create()->append(['oidcauthentication.php', 'uninstall.php', 'composer.json']),
    ],
    'exclude-namespaces' => ['Sritterkh\\WordPressOidcAuthentication'],
    'exclude-classes' => [...$excludes('classes'), ...$excludes('interfaces'), ...$excludes('traits'), 'WP_CLI'],
    'exclude-functions' => $excludes('functions'),
    'exclude-constants' => [...$excludes('constants'), 'ABSPATH', 'WPINC', 'WP_DEBUG', '/^OIDCAUTHENTICATION_/'],
    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
];
