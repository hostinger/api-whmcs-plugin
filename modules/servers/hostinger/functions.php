<?php
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */

declare(strict_types=1);

use HostingerWhmcsVendor\GuzzleHttp\ClientInterface;
use HostingerWhmcsVendor\GuzzleHttp\Exception\GuzzleException;
use Hostinger\Api\VPSVirtualMachineApi;
use Hostinger\ApiException;
use Hostinger\Configuration;
use Hostinger\Model\VPSV1VirtualMachineVirtualMachineResource;
use Hostinger\Model\VPSV2MetricsUsageMetricsResourcePointsInner;
use WHMCS\Database\Capsule;
use WHMCS\Service\Status;

require_once __DIR__ . '/include/constants.php';
// Without vendor/ every API call fails with HOSTINGER_MISSING_VENDOR_ERROR
// (see getHostingerApi()) instead of a fatal error on every WHMCS page.
if (isHostingerVendorInstalled()) {
    require_once __DIR__ . '/vendor/autoload.php';
}
require_once __DIR__ . '/include/adminarea.php';
require_once __DIR__ . '/include/clientarea.php';
require_once __DIR__ . '/include/loaders.php';

function isHostingerVendorInstalled(): bool
{
    return is_file(__DIR__ . '/vendor/autoload.php');
}

/**
 * @throws RuntimeException when vendor/ is missing
 */
function assertHostingerVendorInstalled(): void
{
    if (!isHostingerVendorInstalled()) {
        throw new RuntimeException(HOSTINGER_MISSING_VENDOR_ERROR);
    }
}

/**
 * @throws Exception
 */
function getHostingerApiConfig(array $params): Configuration
{
    assertHostingerVendorInstalled();

    $server = Capsule::table('tblservers')->find($params['serverid']);
    if (!$server) {
        throw new Exception('Server credentials not found');
    }

    $decrypted = localAPI('DecryptPassword', ['password2' => $server->password]);

    return Configuration::getDefaultConfiguration()
        ->setAccessToken($decrypted['password'])
        ->setHost("https://$server->hostname");
}

/**
 * Builds an SDK API object for the service's server, or for $config when given.
 *
 * @template T of object
 * @param class-string<T> $class
 * @return T
 * @throws Exception
 */
function getHostingerApi(string $class, array $params, ?Configuration $config = null): object
{
    assertHostingerVendorInstalled();

    return new $class(config: $config ?? getHostingerApiConfig($params), client: HostingerHttpClient::$client);
}

/**
 * The HTTP client API objects are built with. Null, the default, lets the SDK
 * build its own; tests set a client backed by a Guzzle MockHandler.
 */
final class HostingerHttpClient
{
    public static ?ClientInterface $client = null;
}

function getHostingerVirtualMachineId(array $params): int
{
    return (int) $params['model']->subscriptionid;
}

function getFormattedHostingerPeriod(int $period, string $unit): string
{
    $unit = strtolower($unit);
    switch ($unit) {
        case 'month':
            return $period == 1 ? "1 Month" : "{$period} Months";
        case 'year':
            return $period == 1 ? "1 Year" : "{$period} Years";
        case 'week':
            return $period == 1 ? "1 Week" : "{$period} Weeks";
        case 'day':
            return $period == 1 ? "1 Day" : "{$period} Days";
        default:
            return "{$period} " . ucfirst($unit);
    }
}

function getHostingerDomainStatus(string $state): ?string
{
    return match ($state) {
        VPSV1VirtualMachineVirtualMachineResource::STATE_INITIAL => Status::PENDING,
        VPSV1VirtualMachineVirtualMachineResource::STATE_DESTROYED,
        VPSV1VirtualMachineVirtualMachineResource::STATE_SUSPENDED => Status::TERMINATED,
        VPSV1VirtualMachineVirtualMachineResource::STATE_RUNNING => Status::ACTIVE,
        default => null,
    };
}

function saveHostingerServerParameters(array $params, VPSV1VirtualMachineVirtualMachineResource $resource): void
{
    $data = [
        HOSTINGER_PARAMETER_SUBSCRIPTION_ID => $resource->getSubscriptionId(),
        HOSTINGER_PARAMETER_ACTIONS_LOCK => $resource->getActionsLock(),
        HOSTINGER_PARAMETER_LAST_UPDATE => time(),
        HOSTINGER_PARAMETER_DATA_CENTER_ID => $resource->getDataCenterId(),
    ];

    $template = $resource->getTemplate();
    if ($template) {
        $data[HOSTINGER_PARAMETER_TEMPLATE_ID] = sprintf('%d|%s', $template->getId(), $template->getName());
    }

    $params['model']->serviceProperties->save($data);
    $params['model']->refresh();
}

function getHostingerServerParameter(array $params, string $key): mixed
{
    return $params['model']->serviceProperties->get($key);
}

/**
 * @throws \HostingerWhmcsVendor\Symfony\Component\Serializer\Exception\ExceptionInterface
 * @throws GuzzleException
 * @throws ApiException
 */
function getHostingerServerDetails(array $params, $force = false): array
{
    $actionsLock = getHostingerServerParameter($params, HOSTINGER_PARAMETER_ACTIONS_LOCK);
    $lastUpdate = (int) getHostingerServerParameter($params, HOSTINGER_PARAMETER_LAST_UPDATE);

    if ($force || $actionsLock === 'locked' || time() - $lastUpdate > 5 * 60) {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $virtualMachine = $apiClient->getVirtualMachineDetailsV1(getHostingerVirtualMachineId($params));

        $dedicatedIp = $virtualMachine->getIpv4()[0]?->getAddress();
        $assignedIps = [];
        foreach ($virtualMachine->getIpv4() as $ipv4) {
            if ($dedicatedIp === $ipv4->getAddress()) {
                continue;
            }

            $assignedIps[] = $ipv4->getAddress();
        }
        foreach ($virtualMachine->getIpv6() as $ipv6) {
            $assignedIps[] = $ipv6->getAddress();
        }

        $update = [
            'domain' => $virtualMachine->getHostname(),
            'disklimit' => $virtualMachine->getDisk(),
            'bwlimit' => $virtualMachine->getBandwidth(),
            'dedicatedip' => $dedicatedIp,
            'assignedips' => implode(',', $assignedIps),
            'ns1' => $virtualMachine->getNs1(),
            'ns2' => $virtualMachine->getNs2(),
            'username' => 'root',
            'lastupdate' => Capsule::raw('now()'),
        ];

        $status = getHostingerDomainStatus($virtualMachine->getState());
        if ($status !== null && $status !== $params['domainstatus']) {
            $update['domainstatus'] = $status;
        }

        Capsule::table('tblhosting')
            ->where('id', $params['serviceid'])
            ->update($update);

        saveHostingerServerParameters($params, $virtualMachine);

        $actionsLock = $virtualMachine->getActionsLock();
    }

    return [
        'server' => $params['model'],
        'actions_lock' => $actionsLock,
    ];
}

/**
 * The last non-null disk used_avg, in bytes, over points ordered oldest first.
 *
 * @param VPSV2MetricsUsageMetricsResourcePointsInner[] $points
 */
function getLatestHostingerDiskUsage(array $points): ?float
{
    foreach (array_reverse($points) as $point) {
        $value = $point->getDisk()?->getUsedAvg();
        if ($value !== null) {
            return (float) $value;
        }
    }

    return null;
}

/**
 * Sums bandwidth.total, in bytes, over points whose interval starts in
 * [$from, $to). Null when no point in the range carries a value.
 *
 * @param VPSV2MetricsUsageMetricsResourcePointsInner[] $points
 */
function sumHostingerBandwidth(array $points, int $from, int $to = PHP_INT_MAX): ?float
{
    $sum = null;
    foreach ($points as $point) {
        $timestamp = $point->getTimestamp();
        $total = $point->getBandwidth()?->getTotal();
        if ($timestamp === null || $total === null || $timestamp < $from || $timestamp >= $to) {
            continue;
        }

        $sum = ($sum ?? 0) + $total;
    }

    return $sum;
}

/**
 * 00:00 UTC on the 1st of $now's month, when the Hostinger bandwidth quota resets.
 */
function getHostingerMonthStart(DateTimeImmutable $now): int
{
    return $now->setTimezone(new DateTimeZone('UTC'))->modify('first day of this month midnight')->getTimestamp();
}

/**
 * Whether the 30-day window of the API's hourly (monthly) metrics starts after
 * the 1st, as it does on the 31st, so daily points must fill the gap.
 */
function hostingerHourlyMetricsMissMonthStart(DateTimeImmutable $now): bool
{
    return $now->getTimestamp() - HOSTINGER_HOURLY_METRICS_WINDOW > getHostingerMonthStart($now);
}

/**
 * Builds the tblhosting usage columns, in MB, from v2 metric points: bandwidth
 * used since $monthStart (the API reports per-interval deltas) and the latest
 * disk usage, both from the hourly points. $daily fills the days before the
 * first whole day of $hourly when the hourly window misses the start of the
 * month. A metric the API didn't return leaves its stored usage untouched
 * instead of zeroing it.
 *
 * @param VPSV2MetricsUsageMetricsResourcePointsInner[] $hourly
 * @param VPSV2MetricsUsageMetricsResourcePointsInner[]|null $daily
 */
function getHostingerUsageUpdate(int $monthStart, array $hourly, ?array $daily = null): array
{
    $bandwidth = sumHostingerBandwidth($hourly, $monthStart);

    $firstHourly = ($hourly[0] ?? null)?->getTimestamp();
    if ($daily !== null && $firstHourly !== null && $monthStart < $firstHourly) {
        $cutoff = (int) (ceil($firstHourly / 86400) * 86400);
        $earlier = sumHostingerBandwidth($daily, $monthStart, $cutoff);
        if ($earlier !== null) {
            $bandwidth = $earlier + (sumHostingerBandwidth($hourly, $cutoff) ?? 0);
        }
    }

    $update = ['lastupdate' => Capsule::raw('now()')];

    if ($bandwidth !== null) {
        $update['bwusage'] = $bandwidth / 1024 / 1024;
    }

    $diskUsage = getLatestHostingerDiskUsage($hourly);
    if ($diskUsage !== null) {
        $update['diskusage'] = $diskUsage / 1024 / 1024;
    }

    return $update;
}

/**
 * Fetches one virtual machine's metrics and builds its usage columns. When
 * the daily points needed on the 31st can't be fetched, the failure goes to
 * $onDailyFailure and bandwidth keeps its stored value rather than losing
 * the hours before the hourly window; disk is still updated.
 *
 * @throws Throwable when the monthly metrics can't be fetched
 */
function fetchHostingerUsageUpdate(VPSVirtualMachineApi $apiClient, int $virtualMachineId, DateTimeImmutable $now, callable $onDailyFailure): array
{
    $monthStart = getHostingerMonthStart($now);
    $hourly = $apiClient->getMetricsV2($virtualMachineId, 'monthly')->getPoints() ?? [];
    if (!hostingerHourlyMetricsMissMonthStart($now)) {
        return getHostingerUsageUpdate($monthStart, $hourly);
    }

    try {
        $daily = $apiClient->getMetricsV2($virtualMachineId, '6months')->getPoints() ?? [];
    } catch (Throwable $e) {
        $onDailyFailure($e);
        $update = getHostingerUsageUpdate($monthStart, $hourly);
        unset($update['bwusage']);

        return $update;
    }

    return getHostingerUsageUpdate($monthStart, $hourly, $daily);
}

function markHostingerServerDetailsObsolete(array $params): void
{
    $params['model']->serviceProperties->save([
        HOSTINGER_PARAMETER_LAST_UPDATE => null,
    ]);
}

function makeRedirect(string $url): never
{
    header("Location: {$url}");
    exit();
}

function makeActionLink(array $params, string $action): string
{
    return "clientarea.php?action=productdetails&id={$params['serviceid']}&act={$action}";
}

function getConfigOption(array $params, string $key): mixed
{
    $config = hostinger_ConfigOptions($params);
    $keys = array_keys($config);
    $index = array_search($key, $keys);
    if ($index === false) {
        return null;
    }
    $configKey = sprintf('configoption%d', $index + 1);

    return $params[$configKey] ?? null;
}

/**
 * Writes a failed call to the module log, with the server API token and the
 * service password masked wherever they appear.
 */
function logHostingerError(string $action, array $params, Throwable $e): void
{
    $secrets = array_filter(
        [$params['serverpassword'] ?? null, $params['password'] ?? null, $params['serveraccesshash'] ?? null],
        fn ($value) => is_string($value) && $value !== '',
    );

    logModuleCall('hostinger', $action, $params, $e->getMessage(), formatTraceWithoutArgs($e), array_values($secrets));
}

/**
 * Like getTraceAsString(), but without call arguments, which can carry
 * passwords that the masking above cannot match (PHP truncates them).
 */
function formatTraceWithoutArgs(Throwable $e): string
{
    $lines = [];
    foreach ($e->getTrace() as $i => $frame) {
        $location = isset($frame['file']) ? "{$frame['file']}({$frame['line']})" : '[internal function]';
        $lines[] = "#{$i} {$location}: " . ($frame['class'] ?? '') . ($frame['type'] ?? '') . "{$frame['function']}()";
    }
    $lines[] = '#' . count($lines) . ' {main}';

    return implode("\n", $lines);
}

function extractErrorFromThrowable(Throwable $e): string
{
    if ($e instanceof ApiException) {
        $response = $e->getResponse();
        if ($response) {
            $body = $response->getBody()->getContents();
            $json = json_decode($body, true);
            return $json['message'] ?? $e->getMessage();
        }
    }

    return $e->getMessage();
}


function debug(mixed $data): never
{
    echo '<pre>';
    var_dump($data);
    echo '</pre>';
    die();
}