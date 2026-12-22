<?php

/**
 * Mocked smoke test: runs every module function that calls the Hostinger API
 * against a Guzzle MockHandler, one case per SDK call, and fails on any
 * warning, notice or deprecation raised from module code.
 *
 * Run: php tests/smoke/smoke.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

use HostingerWhmcsVendor\GuzzleHttp\Client;
use HostingerWhmcsVendor\GuzzleHttp\Handler\MockHandler;
use HostingerWhmcsVendor\GuzzleHttp\HandlerStack;
use HostingerWhmcsVendor\GuzzleHttp\Middleware;
use HostingerWhmcsVendor\GuzzleHttp\Psr7\Response;
use WHMCS\Database\Capsule;
use WHMCS\Service\Service;

error_reporting(E_ALL);

$moduleDir = realpath(__DIR__ . '/../../modules/servers/hostinger');
$moduleProblems = [];

set_error_handler(static function (int $level, string $message, string $file, int $line) use ($moduleDir, &$moduleProblems): bool {
    $fromModule = str_starts_with($file, $moduleDir . '/') && !str_starts_with($file, $moduleDir . '/vendor/');
    if ($fromModule || str_starts_with($file, __DIR__)) {
        $moduleProblems[] = "{$message} at {$file}:{$line}";
    }

    return true;
});

require __DIR__ . '/whmcs-stubs.php';
require $moduleDir . '/hostinger.php';

$failures = [];
$passed = 0;

/**
 * Queues responses, runs $call, and checks each request's method, path,
 * query string and exact JSON body (none when the exchange gives no body).
 *
 * @param array<int, array{0: string, 1: string, 2: int, 3: mixed, 4?: array}> $exchanges [method, path, status, response body, request body]
 */
function check(string $name, array $exchanges, callable $call, callable $assert): void
{
    global $failures, $passed;

    $history = [];
    $mock = new MockHandler(array_map(
        fn (array $exchange) => new Response($exchange[2], ['Content-Type' => 'application/json'], json_encode($exchange[3])),
        $exchanges,
    ));
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));
    HostingerHttpClient::$client = new Client(['handler' => $stack]);
    $GLOBALS['moduleLog'] = [];

    try {
        $result = $call();
        $problems = [];

        foreach ($exchanges as $i => [$method, $path]) {
            $request = $history[$i]['request'] ?? null;
            if (!$request) {
                $problems[] = "expected {$method} {$path}, no request sent";
                continue;
            }
            $query = $request->getUri()->getQuery();
            $sent = $request->getUri()->getPath() . ($query !== '' ? "?{$query}" : '');
            if ($request->getMethod() !== $method || $sent !== $path) {
                $problems[] = "expected {$method} {$path}, sent {$request->getMethod()} {$sent}";
            }
            $sentBody = (string) $request->getBody();
            $expectedBody = $exchanges[$i][4] ?? null;
            if ($expectedBody === null ? $sentBody !== '' : json_decode($sentBody, true) !== $expectedBody) {
                $problems[] = "request {$i} body: expected " . json_encode($expectedBody) . ", sent {$sentBody}";
            }
            if ($request->getHeaderLine('Authorization') !== 'Bearer test-api-token') {
                $problems[] = "request {$i} sent without the API token";
            }
        }
        if (count($history) > count($exchanges)) {
            $problems[] = sprintf('sent %d requests, expected %d', count($history), count($exchanges));
        }

        $assertion = $assert($result);
        if ($assertion !== true) {
            $problems[] = $assertion;
        }
    } catch (Throwable $e) {
        $problems = ['threw ' . get_class($e) . ': ' . $e->getMessage()];
    }

    if ($problems) {
        $failures[$name] = $problems;
        echo "FAIL {$name}\n";
    } else {
        $passed++;
        echo "ok   {$name}\n";
    }
}

/**
 * The snake_case fields of vm() were read back into the service properties.
 */
function expectSnakeCaseFieldsRead(Service $model, string $actionsLock = 'unlocked'): bool
{
    $properties = $model->serviceProperties;

    return $properties->get(HOSTINGER_PARAMETER_SUBSCRIPTION_ID) === 'sub-1001'
        && $properties->get(HOSTINGER_PARAMETER_DATA_CENTER_ID) === 11
        && $properties->get(HOSTINGER_PARAMETER_ACTIONS_LOCK) === $actionsLock
        && $properties->get(HOSTINGER_PARAMETER_TEMPLATE_ID) === '1002|Ubuntu 24.04';
}

function expectSuccess(mixed $result): bool|string
{
    return $result === 'success' ?: 'returned ' . var_export($result, true) . ' ' . json_encode($GLOBALS['moduleLog']);
}

function params(): array
{
    $model = new Service();
    $model->subscriptionid = 1001;
    $model->serviceProperties->save([HOSTINGER_PARAMETER_SUBSCRIPTION_ID => 'sub-1001']);

    return [
        'serverid' => 1,
        'serviceid' => 7,
        'serverhostname' => 'developers.hostinger.com',
        'serverpassword' => 'test-api-token',
        'password' => 'service-password',
        'domain' => 'vps.example.com',
        'domainstatus' => 'Active',
        'status' => 'Active',
        'configoption1' => 'hostingercom-vps-kvm2-usd-1m',
        'configoption2' => '11',
        'configoption3' => '1002',
        'customfields' => [],
        'model' => $model,
    ];
}

function vm(array $overrides = []): array
{
    return array_merge([
        'id' => 1001,
        'firewall_group_id' => null,
        'subscription_id' => 'sub-1001',
        'data_center_id' => 11,
        'plan' => 'KVM 2',
        'hostname' => 'vps.example.com',
        'state' => 'running',
        'actions_lock' => 'unlocked',
        'cpus' => 2,
        'memory' => 8192,
        'disk' => 102400,
        'bandwidth' => 8192000,
        'ns1' => '1.1.1.1',
        'ns2' => '8.8.8.8',
        'ipv4' => [['id' => 51, 'address' => '203.0.113.10', 'ptr' => null], ['id' => 52, 'address' => '203.0.113.11', 'ptr' => null]],
        'ipv6' => [['id' => 61, 'address' => '2001:db8::1', 'ptr' => null]],
        'template' => ['id' => 1002, 'name' => 'Ubuntu 24.04', 'description' => 'Ubuntu', 'documentation' => null],
        'created_at' => '2026-12-01T10:00:00Z',
    ], $overrides);
}

function action(string $name, string $state = 'success'): array
{
    return ['id' => 9001, 'name' => $name, 'state' => $state, 'created_at' => '2026-12-22T10:00:00Z', 'updated_at' => '2026-12-22T10:00:05Z'];
}

function subscription(array $overrides = []): array
{
    return array_merge([
        'id' => 'sub-1001',
        'name' => 'KVM 2',
        'status' => 'active',
        'billing_period' => 1,
        'billing_period_unit' => 'month',
        'currency_code' => 'USD',
        'total_price' => 999,
        'renewal_price' => 999,
        'is_auto_renewed' => true,
        'created_at' => '2026-12-01T10:00:00Z',
        'expires_at' => '2027-01-01T10:00:00Z',
        'next_billing_at' => null,
        'upgrade_prices' => [],
    ], $overrides);
}

function point(int $timestamp, ?int $bandwidth, ?int $disk = null): array
{
    return [
        'timestamp' => $timestamp,
        'bandwidth' => $bandwidth === null ? null : ['in' => intdiv($bandwidth, 2), 'out' => $bandwidth - intdiv($bandwidth, 2), 'total' => $bandwidth],
        'disk' => $disk === null ? null : ['used_avg' => $disk, 'used_max' => $disk],
    ];
}

function metrics(string $period, array $points): array
{
    return ['period' => $period, 'resolution' => '1h', 'points' => $points];
}

/**
 * Metric points as the SDK deserializes them from an API response.
 *
 * @return Hostinger\Model\VPSV2MetricsUsageMetricsResourcePointsInner[]
 */
function points(array $points): array
{
    return Hostinger\ObjectSerializer::getSerializer()
        ->deserialize(json_encode(metrics('monthly', $points)), Hostinger\Model\VPSV2MetricsUsageMetricsResource::class, 'json')
        ->getPoints();
}

$vmPath = '/api/vps/v1/virtual-machines/1001';
$error = ['message' => 'Something is wrong', 'correlation_id' => 'abc'];
$mb = 1024 * 1024;

Capsule::$tables['tblservers'] = [(object) ['id' => 1, 'hostname' => 'developers.hostinger.com', 'password' => 'encrypted']];

// Server and product setup
check('TestConnection', [['GET', '/api/vps/v1/virtual-machines', 200, [vm()]]],
    fn () => hostinger_TestConnection(params()),
    fn ($r) => $r === ['success' => true, 'error' => ''] ?: json_encode($r));

check('TestConnection reports an API error', [['GET', '/api/vps/v1/virtual-machines', 401, ['message' => 'Unauthenticated']]],
    fn () => hostinger_TestConnection(params()),
    fn ($r) => ($r['success'] === false && $r['error'] !== '') ?: json_encode($r));

check('Plan dropdown', [['GET', '/api/billing/v1/catalog?category=VPS', 200, [[
    'id' => 'hostingercom-vps-kvm2', 'name' => 'KVM 2', 'category' => 'VPS', 'metadata' => null,
    'prices' => [['id' => 'hostingercom-vps-kvm2-usd-1m', 'name' => 'KVM 2 (1 month)', 'currency' => 'USD', 'price' => 999, 'first_period_price' => 699, 'period' => 1, 'period_unit' => 'month']],
]]]],
    fn () => hostinger_VPSPlanLoader(params()),
    fn ($r) => $r === ['hostingercom-vps-kvm2-usd-1m' => 'KVM 2 - 1 Month'] ?: json_encode($r));

check('Datacenter dropdown', [['GET', '/api/vps/v1/data-centers', 200, [['id' => 11, 'name' => 'nl-srv', 'location' => 'nl', 'city' => 'Amsterdam', 'continent' => 'Europe']]]],
    fn () => hostinger_DataCenterLoader(params()),
    fn ($r) => $r === [11 => 'Amsterdam (NL)'] ?: json_encode($r));

check('OS dropdown', [['GET', '/api/vps/v1/templates', 200, [['id' => 1002, 'name' => 'Ubuntu 24.04', 'description' => 'Ubuntu', 'documentation' => null]]]],
    fn () => hostinger_OSTemplateLoader(params()),
    fn ($r) => $r === ['' => '', 1002 => 'Ubuntu 24.04'] ?: json_encode($r));

// Provisioning
$created = params();
$created['model']->subscriptionid = null;
check('Create', [['POST', '/api/vps/v1/virtual-machines', 200, [
    'order' => ['id' => 1, 'subscription_id' => 'sub-1001', 'status' => 'completed', 'currency' => 'USD', 'subtotal' => 999, 'total' => 999, 'billing_address' => null, 'created_at' => '2026-12-22T10:00:00Z', 'updated_at' => '2026-12-22T10:00:00Z'],
    'virtual_machine' => vm(['state' => 'initial']),
], ['item_id' => 'hostingercom-vps-kvm2-usd-1m', 'setup' => ['template_id' => 1002, 'data_center_id' => 11, 'password' => 'service-password', 'hostname' => 'vps.example.com']]]],
    fn () => hostinger_CreateAccount($created),
    fn ($r) => expectSuccess($r) === true && $created['model']->subscriptionid === 1001
        && $created['model']->customfields[HOSTINGER_PARAMETER_SUBSCRIPTION_ID] === 'sub-1001'
        && expectSnakeCaseFieldsRead($created['model'])
        ?: 'returned ' . var_export($r, true) . ', subscriptionid ' . var_export($created['model']->subscriptionid, true) . ', properties ' . json_encode($created['model']->serviceProperties));

check('Create refuses a second VM', [],
    fn () => hostinger_CreateAccount(params()),
    fn ($r) => $r === 'Virtual Machine already exists' ?: var_export($r, true));

check('Suspend', [['POST', "{$vmPath}/stop", 200, action('stop')]], fn () => hostinger_SuspendAccount(params()), 'expectSuccess');
check('Suspend returns the API message', [['POST', "{$vmPath}/stop", 422, $error]],
    fn () => hostinger_SuspendAccount(params()),
    fn ($r) => $r === 'Something is wrong' ?: var_export($r, true));
check('Unsuspend', [['POST', "{$vmPath}/start", 200, action('start')]], fn () => hostinger_UnsuspendAccount(params()), 'expectSuccess');

check('Terminate', [
    ['DELETE', '/api/billing/v1/subscriptions/sub-1001/auto-renewal/disable', 200, subscription(['is_auto_renewed' => false])],
    ['POST', "{$vmPath}/stop", 200, action('stop')],
], fn () => hostinger_TerminateAccount(params()), 'expectSuccess');

check('Terminate again: renewal already off, VM already stopped', [
    ['DELETE', '/api/billing/v1/subscriptions/sub-1001/auto-renewal/disable', 422, $error],
    ['GET', '/api/billing/v1/subscriptions', 200, [subscription(['is_auto_renewed' => false])]],
    ['POST', "{$vmPath}/stop", 422, $error],
    ['GET', $vmPath, 200, vm(['state' => 'stopped'])],
], fn () => hostinger_TerminateAccount(params()), 'expectSuccess');

check('Terminate a service whose subscription and VM are already gone', [
    ['DELETE', '/api/billing/v1/subscriptions/sub-1001/auto-renewal/disable', 404, $error],
    ['GET', '/api/billing/v1/subscriptions', 200, [subscription(['id' => 'sub-other'])]],
    ['POST', "{$vmPath}/stop", 404, $error],
    ['GET', $vmPath, 404, $error],
], fn () => hostinger_TerminateAccount(params()), 'expectSuccess');

check('Terminate fails while renewal stays on', [
    ['DELETE', '/api/billing/v1/subscriptions/sub-1001/auto-renewal/disable', 500, $error],
    ['GET', '/api/billing/v1/subscriptions', 200, [subscription()]],
], fn () => hostinger_TerminateAccount(params()), fn ($r) => $r === 'Something is wrong' ?: var_export($r, true));

check('Terminate fails while the VM keeps running', [
    ['DELETE', '/api/billing/v1/subscriptions/sub-1001/auto-renewal/disable', 200, subscription(['is_auto_renewed' => false])],
    ['POST', "{$vmPath}/stop", 500, $error],
    ['GET', $vmPath, 200, vm()],
], fn () => hostinger_TerminateAccount(params()), fn ($r) => $r === 'Something is wrong' ?: var_export($r, true));

// Usage update cron
$utc = new DateTimeZone('UTC');
$monthStart = (new DateTimeImmutable('2026-12-01 00:00:00', $utc))->getTimestamp();

check('Usage: month start and when daily points are needed', [], fn () => [
    getHostingerMonthStart(new DateTimeImmutable('2026-12-22 06:00:00', new DateTimeZone('Asia/Tokyo'))),
    hostingerHourlyMetricsMissMonthStart(new DateTimeImmutable('2026-12-30 23:59:00', $utc)),
    hostingerHourlyMetricsMissMonthStart(new DateTimeImmutable('2026-12-31 00:01:00', $utc)),
    hostingerHourlyMetricsMissMonthStart(new DateTimeImmutable('2027-02-28 23:59:00', $utc)),
], fn ($r) => $r === [$monthStart, false, true, false] ?: json_encode($r));

check('Usage: bandwidth since the 1st, latest disk', [], fn () => getHostingerUsageUpdate(
    $monthStart,
    points([
        point($monthStart - 7200, 100 * $mb),
        point($monthStart - 3600, 100 * $mb),
        point($monthStart, 3 * $mb),
        point($monthStart + 3600, 5 * $mb, 2048 * $mb),
        point($monthStart + 7200, null, 3072 * $mb),
        point($monthStart + 10800, null),
    ]),
), fn ($r) => ($r['bwusage'] ?? null) === 8.0 && ($r['diskusage'] ?? null) === 3072.0 ?: json_encode($r));

$firstHourly = $monthStart + 15 * 3600;
check('Usage on the 31st: daily points fill the days before the hourly window', [], fn () => getHostingerUsageUpdate(
    $monthStart,
    points([point($firstHourly, 1 * $mb), point($monthStart + 86400, 10 * $mb)]),
    points([point($monthStart - 86400, 500 * $mb), point($monthStart, 7 * $mb), point($monthStart + 86400, 10 * $mb)]),
), fn ($r) => ($r['bwusage'] ?? null) === 17.0 && !array_key_exists('diskusage', $r) ?: json_encode($r));

check('Usage with no points leaves stored values alone', [], fn () => getHostingerUsageUpdate($monthStart, [], []),
    fn ($r) => array_keys($r) === ['lastupdate'] ?: json_encode($r));

$the31st = new DateTimeImmutable('2026-12-31 15:30:00', $utc);
$fetch = function (DateTimeImmutable $now) {
    $failures = [];
    $update = fetchHostingerUsageUpdate(
        getHostingerApi(Hostinger\Api\VPSVirtualMachineApi::class, params()),
        1001,
        $now,
        function (Throwable $e) use (&$failures) {
            $failures[] = $e;
        },
    );

    return [$update, count($failures)];
};
check('Usage fetch on the 22nd: one monthly call', [
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=monthly', 200, metrics('monthly', [point($monthStart, 2 * $mb, 512 * $mb)])],
], fn () => $fetch(new DateTimeImmutable('2026-12-22 06:00:00', $utc)),
    fn ($r) => ($r[0]['bwusage'] ?? null) === 2.0 && ($r[0]['diskusage'] ?? null) === 512.0 && $r[1] === 0 ?: json_encode($r));
check('Usage fetch on the 31st adds the daily points', [
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=monthly', 200, metrics('monthly', [point($firstHourly, 1 * $mb, 512 * $mb), point($monthStart + 86400, 10 * $mb)])],
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=6months', 200, metrics('6months', [point($monthStart, 7 * $mb)])],
], fn () => $fetch($the31st),
    fn ($r) => ($r[0]['bwusage'] ?? null) === 17.0 && ($r[0]['diskusage'] ?? null) === 512.0 && $r[1] === 0 ?: json_encode($r));
check('Usage fetch on the 31st keeps stored bandwidth when daily points fail', [
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=monthly', 200, metrics('monthly', [point($firstHourly, 1 * $mb, 512 * $mb), point($monthStart + 86400, 10 * $mb)])],
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=6months', 429, $error],
], fn () => $fetch($the31st),
    fn ($r) => !array_key_exists('bwusage', $r[0]) && ($r[0]['diskusage'] ?? null) === 512.0 && $r[1] === 1 ?: json_encode($r));

$realNow = new DateTimeImmutable('now', $utc);
$realMonthStart = getHostingerMonthStart($realNow);
$cronExchanges = [
    ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=monthly', 200, metrics('monthly', [point($realMonthStart - 3600, 100 * $mb), point($realMonthStart, 4 * $mb, 1024 * $mb)])],
];
if (hostingerHourlyMetricsMissMonthStart($realNow)) {
    $cronExchanges[] = ['GET', '/api/vps/v2/virtual-machines/1001/metrics?period=6months', 200, metrics('6months', [])];
}
$cronExchanges[] = ['GET', '/api/vps/v2/virtual-machines/1002/metrics?period=monthly', 500, $error];
Capsule::$tables['tblhosting'] = [
    (object) ['id' => 7, 'server' => 1, 'domainstatus' => 'Active', 'subscriptionid' => '1001', 'bwusage' => 5, 'diskusage' => 5],
    (object) ['id' => 8, 'server' => 1, 'domainstatus' => 'Active', 'subscriptionid' => '', 'bwusage' => 5, 'diskusage' => 5],
    (object) ['id' => 9, 'server' => 1, 'domainstatus' => 'Suspended', 'subscriptionid' => '1002', 'bwusage' => 5, 'diskusage' => 5],
    (object) ['id' => 10, 'server' => 1, 'domainstatus' => 'Terminated', 'subscriptionid' => '1003', 'bwusage' => 5, 'diskusage' => 5],
];
check('Usage update cron: one update per service, a failing VM is skipped', $cronExchanges, function () {
    hostinger_UsageUpdate(params());

    return Capsule::$tables['tblhosting'];
}, function ($rows) {
    $log = $GLOBALS['moduleLog'];
    if ($rows[0]->bwusage !== 4.0 || $rows[0]->diskusage !== 1024.0) {
        return 'service 7 not updated: ' . json_encode($rows[0]);
    }
    if ($rows[1]->bwusage !== 5 || $rows[2]->bwusage !== 5 || $rows[2]->diskusage !== 5 || $rows[3]->bwusage !== 5) {
        return 'skipped or failing services changed: ' . json_encode($rows);
    }

    return (count($log) === 1 && $log[0]['action'] === 'hostinger_UsageUpdate') ?: 'module log: ' . json_encode($log);
});

// Admin and client area actions
$details = params();
check('Update server details', [['GET', $vmPath, 200, vm(['actions_lock' => 'locked'])]],
    fn () => hostinger_UpdateServerDetails($details),
    fn ($r) => expectSuccess($r) === true && expectSnakeCaseFieldsRead($details['model'], 'locked') ?: 'returned ' . var_export($r, true) . ', properties ' . json_encode($details['model']->serviceProperties));
check('Root password', [['PUT', "{$vmPath}/root-password", 200, action('set_root_password'), ['password' => 'n3w-Passw0rd!']]],
    fn () => hostinger_ChangeRootPassword(params(), 'n3w-Passw0rd!'), 'expectSuccess');
check('Panel password', [['PUT', "{$vmPath}/panel-password", 200, action('set_panel_password'), ['password' => 'n3w-Passw0rd!']]],
    fn () => hostinger_ChangePanelPassword(params(), 'n3w-Passw0rd!'), 'expectSuccess');
check('Restart', [['POST', "{$vmPath}/restart", 200, action('restart')]], fn () => hostinger_Restart(params()), 'expectSuccess');
check('Hostname', [['PUT', "{$vmPath}/hostname", 200, action('set_hostname'), ['hostname' => 'new.example.com']]],
    fn () => hostinger_SetHostname(params(), 'new.example.com'), 'expectSuccess');
check('Reinstall', [['POST', "{$vmPath}/recreate", 200, action('recreate'), ['template_id' => 1002, 'password' => 'n3w-Passw0rd!']]],
    fn () => hostinger_Reinstall(params(), 1002, 'n3w-Passw0rd!'), 'expectSuccess');
check('Nameservers', [['PUT', "{$vmPath}/nameservers", 200, action('set_nameservers'), ['ns1' => '1.1.1.1', 'ns2' => '8.8.8.8']]],
    fn () => hostinger_SetNameservers(params(), '1.1.1.1', '8.8.8.8'), 'expectSuccess');
check('Backups list', [['GET', "{$vmPath}/backups", 200, ['data' => [['id' => 3001, 'size' => 1, 'restore_time' => 60, 'location' => 'nl', 'created_at' => '2026-12-21T00:00:00Z']], 'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 1]]]],
    fn () => hostinger_BackupsLoader(params()),
    fn ($r) => (array_keys($r) === [3001] && $r[3001] instanceof DateTime) ?: json_encode($r));
check('Backup restore', [['POST', "{$vmPath}/backups/3001/restore", 200, action('restore_backup')]],
    fn () => hostinger_BackupRestore(params(), 3001), 'expectSuccess');
check('Snapshot', [['GET', "{$vmPath}/snapshot", 200, ['id' => 4001, 'restore_time' => 60, 'created_at' => '2026-12-21T00:00:00Z', 'expires_at' => '2027-01-11T00:00:00Z']]],
    fn () => hostinger_SnapshotsLoader(params()), fn ($r) => $r === 4001 ?: var_export($r, true));
check('Snapshot create', [['POST', "{$vmPath}/snapshot", 200, action('create_snapshot')]], fn () => hostinger_SnapshotCreate(params()), 'expectSuccess');
check('Snapshot restore', [['POST', "{$vmPath}/snapshot/restore", 200, action('restore_snapshot')]], fn () => hostinger_SnapshotRestore(params()), 'expectSuccess');
check('Snapshot delete', [['DELETE', "{$vmPath}/snapshot", 200, action('delete_snapshot')]], fn () => hostinger_SnapshotDelete(params()), 'expectSuccess');
check('Actions list', [['GET', "{$vmPath}/actions", 200, ['data' => [action('restart', 'started')], 'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 1]]]],
    fn () => hostinger_ActionsLoader(params()),
    fn ($r) => (count($r) === 1 && $r[0]->getState() === 'started') ?: json_encode($r));
check('IP addresses', [['GET', $vmPath, 200, vm()]],
    fn () => hostinger_IPAddressLoader(params()),
    fn ($r) => $r === [51 => '203.0.113.10', 52 => '203.0.113.11', 61 => '2001:db8::1'] ?: json_encode($r));
check('PTR record', [['POST', "{$vmPath}/ptr/51", 200, action('create_ptr'), ['domain' => 'vps.example.com']]],
    fn () => hostinger_SetPTRRecords(params(), 51, 'vps.example.com'), 'expectSuccess');

$_REQUEST['act'] = 'Backups';
check('Client area: Backups page', [
    ['GET', $vmPath, 200, vm()],
    ['GET', "{$vmPath}/backups", 200, ['data' => [], 'meta' => ['current_page' => 1, 'per_page' => 15, 'total' => 0]]],
], fn () => hostinger_ClientArea(params()),
    fn ($r) => ($r['tabOverviewReplacementTemplate'] ?? null) === 'templates/clientarea/pages/backups.tpl' && ($r['templateVariables']['error'] ?? null) === null
        ?: json_encode($r));
unset($_REQUEST['act']);

// Secrets never reach the module log unmasked
check('Errors are logged with secrets masked', [['POST', "{$vmPath}/stop", 500, $error]],
    fn () => hostinger_SuspendAccount(params()),
    function () {
        $replace = $GLOBALS['moduleLog'][0]['replace'] ?? [];

        return (in_array('test-api-token', $replace, true) && in_array('service-password', $replace, true))
            ?: 'secrets not masked: ' . json_encode($replace);
    });

if ($moduleProblems) {
    $failures['warnings or deprecations from module code'] = $moduleProblems;
}

foreach ($failures as $name => $problems) {
    echo "\n{$name}:\n  - " . implode("\n  - ", $problems) . "\n";
}

printf("\n%d passed, %d failed on PHP %s\n", $passed, count($failures), PHP_VERSION);

exit($failures ? 1 : 0);
