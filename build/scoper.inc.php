<?php

/**
 * php-scoper config for build/build-vendor.sh: every third-party namespace in
 * the module's vendor/ gets the HostingerWhmcsVendor\ prefix, so no class the
 * module loads can clash with a different version WHMCS bundles. The SDK's own
 * Hostinger\ namespace stays as it is.
 */

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

// Files that only define global functions or classes, each behind an
// existence check, so a copy WHMCS loads first is simply reused.
$globals = Finder::create()->files()->in('vendor')->path([
    '#^symfony/polyfill-#',
    '#^symfony/deprecation-contracts/function\.php$#',
    '#^ralouphie/getallheaders/src/getallheaders\.php$#',
]);
$globalFiles = array_map(static fn (SplFileInfo $file) => (string) $file->getRealPath(), iterator_to_array($globals, false));

return [
    'prefix' => 'HostingerWhmcsVendor',
    'finders' => [
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->ignoreDotFiles(false)
            ->in('vendor')
            ->notPath('#^composer/(autoload_.*|ClassLoader|InstalledVersions|platform_check|installed)\.php$#')
            // The SDK's generated docs and tests are most of its size and never run.
            ->notPath('#^hostinger/api-php-sdk/(docs/|tests/|README\.md$|CODEOWNERS$|phpstan\.neon$|phpunit\.xml\.dist$)#'),
    ],
    'exclude-files' => $globalFiles,
    'exclude-namespaces' => ['Hostinger', 'Symfony\\Polyfill'],
    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
];
