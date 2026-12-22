#!/bin/sh
# Builds hostinger-whmcs-module.zip in the repository root: the module with
# its prefixed vendor/, laid out to upload into the WHMCS root directory.
# The release workflow attaches it to each release; the checks workflow
# uploads it as the hostinger-whmcs-module artifact.
set -eu

root=$(cd "$(dirname "$0")/.." && pwd)
"$root/build/build-vendor.sh"

cd "$root"
zip="$root/hostinger-whmcs-module.zip"
rm -f "$zip"
files=$(mktemp)
trap 'rm -f "$files"' EXIT
git ls-files -- LICENSE modules/servers/hostinger > "$files"
find modules/servers/hostinger/vendor -type f >> "$files"
php -r '
    $paths = file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $zip = new ZipArchive();
    if (!in_array("modules/servers/hostinger/hostinger.php", $paths, true) || $zip->open($argv[1], ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        fwrite(STDERR, "cannot build $argv[1]\n");
        exit(1);
    }
    foreach ($paths as $path) {
        if (!is_file($path) || !$zip->addFile($path, $path)) {
            fwrite(STDERR, "cannot add $path\n");
            exit(1);
        }
    }
    exit($zip->close() ? 0 : 1);
' "$zip" "$files"
echo "$zip"
