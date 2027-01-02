#!/usr/bin/env bash
# Builds the release archive of the plugin for installations without Composer: the plugin with a scoped vendor
# directory (PHP-Scoper), so its dependencies cannot conflict with other plugins.
#
#   packages/wordpress-chevalier-sso/.build/build-release.sh [--wordpress-org] <version> [output directory]
#
# --wordpress-org leaves out the bundled translations (only the .pot remains): the plugin directory delivers them from
# translate.wordpress.org. The archive is then named chevalier-sso-<version>-wordpress-org.zip.
#
# The libraries of the monorepository are taken from the working tree (path repositories) with the given version.
set -euo pipefail

# The plugin slug in the plugin directory: the folder in the archive and the text domain.
slug=chevalier-sso
wordpress_org=false
if [ "${1:-}" = "--wordpress-org" ]; then
    wordpress_org=true
    shift
fi
version=${1:?"Usage: $0 <version> [output directory]"}
build=$(cd "$(dirname "$0")" && pwd)
plugin=$(dirname "$build")
root=$(cd "$plugin/../.." && pwd)
output=$(mkdir -p "${2:-$plugin/dist}" && cd "${2:-$plugin/dist}" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

composer install --working-dir="$build/tools" --no-interaction --no-progress --quiet

# 1. The plugin files and its dependencies, without development files.
mkdir -p "$work/source"
for file in chevalier-sso.php uninstall.php readme.txt LICENSE CHANGELOG.md README.md composer.json src templates assets languages; do
    cp -R "$plugin/$file" "$work/source/"
done
sed -i.bak "s/^ \* Version: .*/ * Version:           $version/" "$work/source/chevalier-sso.php" && rm "$work/source/chevalier-sso.php.bak"
sed -i.bak "s/^Stable tag: .*/Stable tag: $version/" "$work/source/readme.txt" && rm "$work/source/readme.txt.bak"
sed -i.bak "s/public const VERSION = '[^']*';/public const VERSION = '$version';/" "$work/source/src/Plugin.php" && rm "$work/source/src/Plugin.php.bak"
php -r '
    [$file, $root, $version] = array_slice($argv, 1);
    $composer = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    // Libraries in the version of the archive; development builds (e.g. 1.0.0-dev) use the branch alias, which
    // satisfies the version ranges between the packages.
    $libraries = preg_match("/^\\d+\\.\\d+\\.\\d+$/", $version) === 1 ? $version : strtok($version, ".") . ".x-dev";
    $packages = [];
    foreach (glob($root . "/packages/*/composer.json") as $manifest) {
        $packages[json_decode(file_get_contents($manifest), true)["name"]] = $libraries;
    }
    unset($composer["require-dev"], $composer["autoload-dev"]);
    $composer["version"] = $version;
    // Development builds of the libraries for versions such as 1.1.0-dev.
    $composer["minimum-stability"] = "dev";
    $composer["prefer-stable"] = true;
    $composer["repositories"] = [["type" => "path", "url" => $root . "/packages/*", "options" => ["symlink" => false, "versions" => $packages]]];
    // PHP 8.4 provides what these polyfills add.
    $composer["replace"] = ["symfony/polyfill-ctype" => "*", "symfony/polyfill-mbstring" => "*", "symfony/polyfill-php80" => "*", "symfony/polyfill-php81" => "*", "symfony/polyfill-php83" => "*", "symfony/polyfill-php84" => "*"];
    $composer["require"]["ext-ctype"] = "*";
    $composer["require"]["ext-mbstring"] = "*";
    $composer["config"] = ["sort-packages" => true, "platform" => ["php" => "8.4.0"]];
    file_put_contents($file, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
' "$work/source/composer.json" "$root" "$version"
COMPOSER_ROOT_VERSION=$version composer install --working-dir="$work/source" --no-dev --no-interaction --no-progress --quiet --no-plugins --no-scripts

# 2. Scoping, then an authoritative class map of the scoped code.
(cd "$work/source" && php "$build/tools/vendor/bin/php-scoper" add-prefix --config="$build/scoper.inc.php" --output-dir="$work/scoped" --no-interaction --quiet --force)
composer dump-autoload --working-dir="$work/scoped" --classmap-authoritative --no-dev --no-interaction --quiet --no-plugins --no-scripts
for file in readme.txt LICENSE CHANGELOG.md README.md assets languages; do
    cp -R "$work/source/$file" "$work/scoped/"
done
rm -f "$work/scoped/composer.lock" "$work/scoped/vendor/composer/installed.json" "$work/scoped/vendor/composer/installed.php" "$work/scoped/vendor/composer/InstalledVersions.php"
# composer.json of the plugin with the released versions of the libraries: documents the contents of vendor/ (which
# are prefixed with ChevalierSsoVendor\); installations with Composer require the package instead.
php -r '
    [$source, $target, $version] = array_slice($argv, 1);
    $composer = json_decode(file_get_contents($source), true, flags: JSON_THROW_ON_ERROR);
    unset($composer["require-dev"], $composer["autoload-dev"], $composer["scripts"], $composer["minimum-stability"]);
    $composer["version"] = $version;
    $composer["require"] = array_map(static fn(string $constraint): string => $constraint === "self.version" ? $version : $constraint, $composer["require"]);
    $composer["config"] = ["sort-packages" => true];
    file_put_contents($target, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
' "$plugin/composer.json" "$work/scoped/composer.json" "$version"

# The version appears in the plugin header, in readme.txt and in Plugin::VERSION (versions of stylesheets and scripts).
for check in "chevalier-sso.php: \* Version: *$version\$" "readme.txt:^Stable tag: $version\$" "src/Plugin.php:public const VERSION = '$version';"; do
    if ! grep -Eq "${check#*:}" "$work/scoped/${check%%:*}"; then
        echo "The version $version is missing in ${check%%:*}." >&2
        exit 1
    fi
done

# 3. The archive: one folder named after the plugin slug, as WordPress expects.
mv "$work/scoped" "$work/$slug"
archive="$output/$slug-$version.zip"
if [ "$wordpress_org" = true ]; then
    find "$work/$slug/languages" -type f ! -name '*.pot' -delete
    archive="$output/$slug-$version-wordpress-org.zip"
fi
rm -f "$archive"
(cd "$work" && find "$slug" -exec touch -t 202601010000 {} + && find "$slug" -type f | LC_ALL=C sort | zip -qX "$archive" -@)
echo "$archive"
