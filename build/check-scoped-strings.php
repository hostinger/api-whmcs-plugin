<?php

/**
 * Fails when php-scoper prefixed a string literal that does not name a
 * prefixed class, function or namespace, e.g. Symfony's regex replacement
 * '_\\0' turned into 'HostingerWhmcsVendor\_', which broke every request body.
 *
 * Usage: php build/check-scoped-strings.php <scoped vendor dir>
 */

declare(strict_types=1);

const PREFIX = 'HostingerWhmcsVendor\\';

$vendor = rtrim($argv[1] ?? '', '/');
$classmap = require "{$vendor}/composer/autoload_classmap.php";

// Top-level namespaces php-scoper prefixed, e.g. GuzzleHttp, Symfony, Psr.
$roots = [];
foreach (array_keys($classmap) as $class) {
    if (str_starts_with($class, PREFIX)) {
        $roots[explode('\\', substr($class, strlen(PREFIX)))[0]] = true;
    }
}

$problems = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($vendor, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $contents = (string) file_get_contents($file->getPathname());
    foreach (token_get_all($contents) as $token) {
        if (!is_array($token) || !in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            continue;
        }
        // php-scoper's own addition next to a global function check, harmless:
        // function_exists('iconv') && !function_exists('Prefix\iconv')
        $name = substr(str_replace('\\\\', '\\', substr($token[1], 1, -1)), strlen(PREFIX));
        if (preg_match('/^[a-z_][a-z0-9_]*$/i', $name) && str_contains($contents, "function_exists('{$name}') && !\\function_exists({$token[1]})")) {
            continue;
        }
        $text = str_replace('\\\\', '\\', $token[1]);
        $offset = 0;
        while (($at = strpos($text, PREFIX, $offset)) !== false) {
            $offset = $at + strlen(PREFIX);
            preg_match('/^\\\\?([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)/', substr($text, $offset), $match);
            if (!isset($roots[$match[1] ?? ''])) {
                $problems[] = substr($file->getPathname(), strlen($vendor) + 1) . ":{$token[2]}: {$token[1]}";
            }
        }
    }
}

if ($problems) {
    fwrite(STDERR, "php-scoper prefixed strings that name no prefixed class or namespace:\n  " . implode("\n  ", $problems) . "\n");
    exit(1);
}
