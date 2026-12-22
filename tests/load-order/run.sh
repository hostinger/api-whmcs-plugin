#!/bin/sh
# Installs each WHMCS vendor stand-in and runs check.php with the module's
# autoloader loaded after and before it. To check an unpacked WHMCS too, run
# check.php with its folder, under PHP with the ionCube loader.
set -eu
cd "$(dirname "$0")"
status=0
for dir in whmcs-8.13 whmcs-9.1; do
    composer install --quiet --no-interaction --no-progress --working-dir="$dir"
    for order in whmcs-first module-first; do
        php check.php "$dir" "$order" || { echo "FAIL $dir $order"; status=1; }
    done
done
exit "$status"
