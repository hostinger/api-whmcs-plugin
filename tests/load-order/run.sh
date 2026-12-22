#!/bin/sh
# Installs each Illuminate Container version and runs check.php with the
# module's autoloader loaded before and after it.
set -eu
cd "$(dirname "$0")"
status=0
for dir in illuminate-7 illuminate-9; do
    composer install --quiet --no-interaction --no-progress --working-dir="$dir"
    for order in module-first illuminate-first; do
        php check.php "$dir" "$order" || { echo "FAIL $dir $order"; status=1; }
    done
done
exit "$status"
