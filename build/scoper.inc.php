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

// php-scoper takes these strings for global or class names and prefixes them,
// which breaks them: the serializer's name converters turned itemId into
// "itemhostingerwhmcsvendor\_d" in every request body. Each is put back to the
// source literal; the build fails if one is no longer found.
// build/check-scoped-strings.php catches any new one.
$bs = '\\';
$restore = [
    'symfony/serializer/NameConverter/CamelCaseToSnakeCaseNameConverter.php' => ['_' => "_{$bs}{$bs}0"],
    'symfony/serializer/NameConverter/SnakeCaseToCamelCaseNameConverter.php' => ['_' => "_{$bs}{$bs}0"],
    'symfony/string/Inflector/FrenchInflector.php' => [
        "mes{$bs}2s" => "mes{$bs}2s",
        "Mes{$bs}2s" => "Mes{$bs}2s",
        "ma{$bs}1" => "ma{$bs}1",
        "Ma{$bs}1" => "Ma{$bs}1",
        "mon{$bs}1" => "mon{$bs}1",
        "Mon{$bs}1" => "Mon{$bs}1",
    ],
    'guzzlehttp/guzzle/src/Handler/CurlFactory.php' => ['CURLOPT_SEEKFUNCTION' => 'CURLOPT_SEEKFUNCTION'],
    'symfony/string/AbstractUnicodeString.php' => ['Normalizer::NFKC_CF' => 'Normalizer::NFKC_CF'],
];
$restoreStrings = static function (string $filePath, string $prefix, string $contents) use ($restore, $bs): string {
    foreach ($restore as $file => $literals) {
        if (!str_ends_with($filePath, "/vendor/{$file}")) {
            continue;
        }
        foreach ($literals as $scoped => $original) {
            $search = "'{$prefix}{$bs}{$scoped}'";
            if (!str_contains($contents, $search)) {
                throw new RuntimeException("expected {$search} in {$file}: update build/scoper.inc.php");
            }
            $contents = str_replace($search, "'{$original}'", $contents);
        }
    }

    return $contents;
};

return [
    'prefix' => 'HostingerWhmcsVendor',
    'patchers' => [$restoreStrings],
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
