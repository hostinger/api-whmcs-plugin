#!/bin/sh
# Builds modules/servers/hostinger/vendor/ from composer.lock with every
# third-party namespace prefixed (see build/scoper.inc.php). vendor/ is not in
# git: it ships in the release zip (build/build-release-zip.sh).
set -eu

root=$(cd "$(dirname "$0")/.." && pwd)
module="$root/modules/servers/hostinger"
scoper_version=0.18.20
scoper_sha256=5e35e4a89ea53b2c70a19bfa8a856e4f9080aa12eb13a5bce650bb69d08eb122
scoper="$root/build/php-scoper-$scoper_version.phar"

if [ ! -f "$scoper" ]; then
    curl -fsSL -o "$scoper" "https://github.com/humbug/php-scoper/releases/download/$scoper_version/php-scoper.phar"
fi
php -r 'exit(hash_file("sha256", $argv[1]) === $argv[2] ? 0 : 1);' "$scoper" "$scoper_sha256" \
    || { echo "php-scoper checksum mismatch: $scoper" >&2; exit 1; }

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# GIT_DIR and COMPOSER_ROOT_VERSION keep the current commit out of
# vendor/composer/installed.php, so the build is the same on every commit.
export GIT_DIR=/nonexistent COMPOSER_ROOT_VERSION=dev-main

cp "$module/composer.json" "$module/composer.lock" "$work/"
composer install --working-dir="$work" --no-dev --prefer-dist --no-autoloader --no-plugins --no-scripts --no-interaction --no-progress

(cd "$work" && php "$scoper" add-prefix --config="$root/build/scoper.inc.php" --output-dir="$work/build/vendor" --force --no-interaction)

cp "$module/composer.json" "$module/composer.lock" "$work/build/"
composer dump-autoload --working-dir="$work/build" --no-dev --classmap-authoritative --no-interaction --quiet
# php-scoper's own autoload wrapper is never loaded: the module requires
# vendor/autoload.php.
rm "$work/build/vendor/scoper-autoload.php"

# Composer writes its runtime version data at install, not on dump-autoload,
# and the classmap points at it. It stays unprefixed, as Composer shares it.
cp "$work/vendor/composer/InstalledVersions.php" "$work/vendor/composer/installed.php" "$work/build/vendor/composer/"

# Composer skips a files-autoload entry whose ID (a hash of package name and
# path) another autoloader already included, and WHMCS ships some of the same
# packages unprefixed. Give the module's entries IDs of their own.
for file in "$work/build/vendor/composer/autoload_files.php" "$work/build/vendor/composer/autoload_static.php"; do
    php -r '$f = $argv[1]; file_put_contents($f, preg_replace("/\x27([0-9a-f]{32})\x27 => /", "\x27hostinger-whmcs-\$1\x27 => ", file_get_contents($f)));' "$file"
done

# Every class the module can serve must exist and be prefixed, the SDK's
# Hostinger\, Composer's own, or a Symfony polyfill (whose stubs are global
# on purpose).
php -r '
    $leaked = [];
    $missing = [];
    foreach (require $argv[1] as $class => $file) {
        if (!is_file($file)) {
            $missing[] = $class;
        }
        if (!preg_match("/^(HostingerWhmcsVendor|Hostinger|Composer|Symfony\\\\Polyfill)\\\\/", $class) && !str_contains($file, "/symfony/polyfill-")) {
            $leaked[] = $class;
        }
    }
    if ($leaked || $missing) {
        fwrite(STDERR, "unprefixed classes in vendor/: " . implode(", ", $leaked) . "\nclassmap entries without a file: " . implode(", ", $missing) . "\n");
        exit(1);
    }
' "$work/build/vendor/composer/autoload_classmap.php"

php "$root/build/check-scoped-strings.php" "$work/build/vendor"

rm -rf "$module/vendor"
mv "$work/build/vendor" "$module/vendor"
