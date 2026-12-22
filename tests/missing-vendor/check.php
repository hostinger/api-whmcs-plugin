<?php

/**
 * vendor/ ships only in the release zip. Copies the module without it and
 * checks every action, Test Connection, the dropdown loaders, the usage cron
 * and the client area end with the "download the release zip" error, never a
 * fatal error or a warning.
 *
 * Run: php tests/missing-vendor/check.php
 */

declare(strict_types=1);

use WHMCS\Service\Service;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    fwrite(STDERR, "FAIL PHP warning or notice: {$message} at {$file}:{$line}\n");
    exit(1);
});

$source = realpath(__DIR__ . '/../../modules/servers/hostinger');
$copy = sys_get_temp_dir() . '/hostinger-missing-vendor-' . getmypid();
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $relative = substr($file->getPathname(), strlen($source) + 1);
    if (str_starts_with($relative, 'vendor/')) {
        continue;
    }
    is_dir(dirname("{$copy}/{$relative}")) || mkdir(dirname("{$copy}/{$relative}"), 0777, true);
    copy($file->getPathname(), "{$copy}/{$relative}");
}
register_shutdown_function(static fn () => exec('rm -rf ' . escapeshellarg($copy)));

require __DIR__ . '/../smoke/whmcs-stubs.php';
require "{$copy}/hostinger.php";

$model = new Service();
$model->subscriptionid = 1001;
$model->serviceProperties->save([HOSTINGER_PARAMETER_SUBSCRIPTION_ID => 'sub-1001']);
$params = [
    'serverid' => 1,
    'serverhostname' => 'developers.hostinger.com',
    'serverpassword' => 'test-api-token',
    'password' => 'service-password',
    'domain' => 'vps.example.com',
    'status' => 'Active',
    'configoption1' => 'plan',
    'configoption2' => '11',
    'configoption3' => '1002',
    'customfields' => [],
    'model' => $model,
];

$failures = [];
$expect = static function (string $name, callable $call, callable $isExpected) use (&$failures): void {
    try {
        $result = $call();
    } catch (Throwable $e) {
        $result = $e;
    }
    if (!$isExpected($result)) {
        $failures[] = "{$name}: " . ($result instanceof Throwable ? get_class($result) . ': ' . $result->getMessage() : var_export($result, true));
    }
};
$isError = static fn ($result) => $result === HOSTINGER_MISSING_VENDOR_ERROR;
$throwsError = static fn ($result) => $result instanceof RuntimeException && $result->getMessage() === HOSTINGER_MISSING_VENDOR_ERROR;

$expect('TestConnection', fn () => hostinger_TestConnection($params), fn ($r) => $r === ['success' => false, 'error' => HOSTINGER_MISSING_VENDOR_ERROR]);

$newService = new Service();
$expect('CreateAccount', fn () => hostinger_CreateAccount(['model' => $newService] + $params), $isError);

foreach ([
    'SuspendAccount' => [],
    'UnsuspendAccount' => [],
    'TerminateAccount' => [],
    'ChangeRootPassword' => ['new-password'],
    'ChangePanelPassword' => ['new-password'],
    'Restart' => [],
    'SetHostname' => ['vps.example.com'],
    'Reinstall' => [1002],
    'SetNameservers' => ['ns1.example.com'],
    'BackupRestore' => [1],
    'SnapshotCreate' => [],
    'SnapshotRestore' => [],
    'SnapshotDelete' => [],
    'SetPTRRecords' => [1, 'vps.example.com'],
    'UpdateServerDetails' => [],
] as $action => $args) {
    $expect($action, fn () => ("hostinger_{$action}")($params, ...$args), $isError);
}

foreach (['DataCenter', 'OSTemplate', 'VPSPlan', 'Backups', 'Snapshots', 'Actions', 'IPAddress'] as $loader) {
    $expect("{$loader}Loader", fn () => ("hostinger_{$loader}Loader")($params), $throwsError);
}

$GLOBALS['moduleLog'] = [];
$expect('UsageUpdate', fn () => hostinger_UsageUpdate($params), fn ($r) => $r === null && ($GLOBALS['moduleLog'][0]['response'] ?? null) === HOSTINGER_MISSING_VENDOR_ERROR);

$expect('ClientArea', fn () => hostinger_ClientArea($params), fn ($r) => ($r['tabOverviewReplacementTemplate'] ?? null) === 'templates/clientarea/error.tpl');

foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL {$failure}\n");
}
printf("%s   module without vendor/, PHP %s\n", $failures ? 'FAIL' : 'ok', PHP_VERSION);
exit($failures ? 1 : 0);
