<?php
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
/** @noinspection PhpUnused */

declare(strict_types=1);

use Hostinger\Api\BillingSubscriptionsApi;
use Hostinger\Api\VPSBackupsApi;
use Hostinger\Api\VPSPTRRecordsApi;
use Hostinger\Api\VPSSnapshotsApi;
use Hostinger\Api\VPSVirtualMachineApi;
use Hostinger\Configuration;
use Hostinger\ApiException;
use Hostinger\Model\BillingV1SubscriptionSubscriptionResource;
use Hostinger\Model\VPSV1VirtualMachineHostnameUpdateRequest;
use Hostinger\Model\VPSV1VirtualMachineNameserversUpdateRequest;
use Hostinger\Model\VPSV1VirtualMachinePanelPasswordUpdateRequest;
use Hostinger\Model\VPSV1VirtualMachinePTRStoreRequest;
use Hostinger\Model\VPSV1VirtualMachinePurchaseRequest;
use Hostinger\Model\VPSV1VirtualMachineRecreateRequest;
use Hostinger\Model\VPSV1VirtualMachineRootPasswordUpdateRequest;
use Hostinger\Model\VPSV1VirtualMachineSetupRequest;
use Hostinger\Model\VPSV1VirtualMachineVirtualMachineResource;
use WHMCS\Database\Capsule;
use WHMCS\Module\Server\CustomAction;
use WHMCS\Service\Status;
use WHMCS\Module\Server\CustomActionCollection;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once 'functions.php';

function hostinger_MetaData(): array
{
    return [
        'DisplayName' => 'Hostinger',
        'APIVersion'  => '1.0',
        'RequiresServer' => true,
    ];
}

function hostinger_TestConnection(array $params): array
{
    $config = Configuration::getDefaultConfiguration()
        ->setAccessToken($params['serverpassword'])
        ->setHost('https://' . $params['serverhostname']);

    try {
        getHostingerApi(VPSVirtualMachineApi::class, $params, $config)->getVirtualMachinesV1();

        $success = true;
        $errorMsg = '';
    } catch (Throwable $e) {
        $success = false;
        $errorMsg = $e->getMessage();
    }

    return [
        'success' => $success,
        'error' => $errorMsg,
    ];
}

function hostinger_ConfigOptions(array $params): array
{
    return [
        HOSTINGER_CONFIG_LABEL_PLAN => [
            'Type'       => 'dropdown',
            'Loader'     => 'hostinger_VPSPlanLoader',
            'SimpleMode' => true,
        ],
        HOSTINGER_CONFIG_LABEL_DATACENTER => [
            'Type'       => 'dropdown',
            'Loader'     => 'hostinger_DataCenterLoader',
            'SimpleMode' => true,
            'Description' => 'Optional default',
        ],
        HOSTINGER_CONFIG_LABEL_OS => [
            'Type'       => 'dropdown',
            'Loader'     => 'hostinger_OSTemplateLoader',
            'SimpleMode' => true,
            'Description' => 'Optional default',
        ],
    ];
}

/**
 * Templating
 */
function hostinger_ClientArea(array $params): array
{
    return hostinger_ParseClientAreaRequest($params);
}

function hostinger_AdminCustomButtonArray(): array
{
    return [
        'Restart' => 'Restart',
        'Update Details' => 'UpdateServerDetails',
    ];
}

/**
 * Built-in functions
 */
function hostinger_UsageUpdate(array $params): void
{
    $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $monthStart = getHostingerMonthStart($now);
    $needsDaily = hostingerHourlyMetricsMissMonthStart($now);

    $services = Capsule::table('tblhosting')
        ->where('server', $params['serverid'])
        ->whereIn('domainstatus', [Status::ACTIVE, Status::SUSPENDED])
        ->get();

    foreach ($services as $service) {
        $virtualMachineId = (int) $service->subscriptionid;
        if (!$virtualMachineId) {
            continue;
        }

        try {
            $update = getHostingerUsageUpdate(
                $monthStart,
                $apiClient->getMetricsV2($virtualMachineId, 'monthly')->getPoints() ?? [],
                $apiClient->getMetricsV2($virtualMachineId, 'daily')->getPoints() ?? [],
                $needsDaily ? ($apiClient->getMetricsV2($virtualMachineId, '6months')->getPoints() ?? []) : null,
            );

            Capsule::table('tblhosting')
                ->where('id', $service->id)
                ->update($update);
        } catch (Throwable $e) {
            logHostingerError(__FUNCTION__, $params, $e);
        }
    }
}

function hostinger_CreateAccount(array $params): string
{
    if ($params['model']->subscriptionid) {
        return 'Virtual Machine already exists';
    }

    try {
        $planPriceId  = $params['configoption1'];
        $datacenterId = (int) ($params['customfields'][HOSTINGER_PARAMETER_DATA_CENTER_ID] ?? 0) ?: (int) $params['configoption2'];
        $templateId   = (int) ($params['customfields'][HOSTINGER_PARAMETER_TEMPLATE_ID] ?? 0) ?: (int) $params['configoption3'];
        $password     = $params['password'];
        $hostname     = $params['domain'] ?: null;

        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $response = $apiClient->purchaseNewVirtualMachineV1(
            (new VPSV1VirtualMachinePurchaseRequest())
                ->setItemId($planPriceId)
                ->setSetup(
                    (new VPSV1VirtualMachineSetupRequest())
                        ->setTemplateId($templateId)
                        ->setHostname($hostname)
                        ->setDataCenterId($datacenterId)
                        ->setPassword($password)
                )
        );
        $params['model']->customfields[HOSTINGER_PARAMETER_SUBSCRIPTION_ID] = $response->getOrder()->getSubscriptionId();
        $params['model']->subscriptionid = $response->getVirtualMachine()->getId();
        $params['model']->save();

        saveHostingerServerParameters($params, $response->getVirtualMachine());
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SuspendAccount(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->stopVirtualMachineV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_UnsuspendAccount(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->startVirtualMachineV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

/**
 * The public API has no way to cancel a subscription, so Terminate turns off
 * auto-renewal and stops the virtual machine. The subscription stays paid
 * until its term ends. Running it again is safe: renewal already turned off
 * or a virtual machine already stopped counts as done.
 */
function hostinger_TerminateAccount(array $params): string
{
    $subscriptionId = getHostingerServerParameter($params, HOSTINGER_PARAMETER_SUBSCRIPTION_ID);
    if (!$subscriptionId) {
        return 'Subscription ID not found';
    }

    try {
        $config = getHostingerApiConfig($params);

        $subscriptions = getHostingerApi(BillingSubscriptionsApi::class, $params, $config);
        runHostingerIdempotent(
            fn () => $subscriptions->disableAutoRenewalV1((string) $subscriptionId),
            fn () => isHostingerAutoRenewalOff($subscriptions, (string) $subscriptionId),
        );

        $virtualMachines = getHostingerApi(VPSVirtualMachineApi::class, $params, $config);
        $virtualMachineId = getHostingerVirtualMachineId($params);
        runHostingerIdempotent(
            fn () => $virtualMachines->stopVirtualMachineV1($virtualMachineId),
            fn () => isHostingerVirtualMachineStopped($virtualMachines, $virtualMachineId),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

/**
 * Runs $action; an API error from it still counts as done when $isDone()
 * confirms the end state already holds.
 *
 * @throws Throwable
 */
function runHostingerIdempotent(callable $action, callable $isDone): void
{
    try {
        $action();
    } catch (ApiException $e) {
        if (!$isDone()) {
            throw $e;
        }
    }
}

/**
 * @throws Throwable
 */
function isHostingerAutoRenewalOff(BillingSubscriptionsApi $apiClient, string $subscriptionId): bool
{
    foreach ($apiClient->getSubscriptionListV1() as $subscription) {
        if ($subscription->getId() !== $subscriptionId) {
            continue;
        }

        return $subscription->getIsAutoRenewed() === false || in_array($subscription->getStatus(), [
            BillingV1SubscriptionSubscriptionResource::STATUS_NOT_RENEWING,
            BillingV1SubscriptionSubscriptionResource::STATUS_CANCELLED,
        ], true);
    }

    // A subscription the account no longer lists has ended and cannot renew.
    return true;
}

/**
 * @throws Throwable
 */
function isHostingerVirtualMachineStopped(VPSVirtualMachineApi $apiClient, int $virtualMachineId): bool
{
    try {
        $state = $apiClient->getVirtualMachineDetailsV1($virtualMachineId)->getState();
    } catch (ApiException $e) {
        // A virtual machine that no longer exists is as stopped as it gets.
        if ($e->getResponse()?->getStatusCode() === 404) {
            return true;
        }

        throw $e;
    }

    return in_array($state, [
        VPSV1VirtualMachineVirtualMachineResource::STATE_STOPPED,
        VPSV1VirtualMachineVirtualMachineResource::STATE_STOPPING,
        VPSV1VirtualMachineVirtualMachineResource::STATE_SUSPENDED,
        VPSV1VirtualMachineVirtualMachineResource::STATE_DESTROYED,
    ], true);
}

function hostinger_ChangeRootPassword(array $params, string $password): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->setRootPasswordV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            vPSV1VirtualMachineRootPasswordUpdateRequest: (new VPSV1VirtualMachineRootPasswordUpdateRequest())
                ->setPassword($password),
        );

        $result = localAPI('EncryptPassword', ['password2' => '--- ENCRYPTED ---']);

        $params['model']->password = $result['password'];
        $params['model']->save();
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_ChangePanelPassword(array $params, string $password): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->setPanelPasswordV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            vPSV1VirtualMachinePanelPasswordUpdateRequest: (new VPSV1VirtualMachinePanelPasswordUpdateRequest())
                ->setPassword($password),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_Restart(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->restartVirtualMachineV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SetHostname(array $params, string $hostname): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->setHostnameV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            vPSV1VirtualMachineHostnameUpdateRequest: (new VPSV1VirtualMachineHostnameUpdateRequest())
                ->setHostname($hostname),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_Reinstall(array $params, int $templateId, ?string $password = null, ?int $postInstallScript = null): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->recreateVirtualMachineV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            vPSV1VirtualMachineRecreateRequest: (new VPSV1VirtualMachineRecreateRequest())
                ->setTemplateId($templateId)
                ->setPassword($password)
                ->setPostInstallScriptId($postInstallScript),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SetNameservers(array $params, string $ns1, ?string $ns2 = null): string
{
    try {
        $apiClient = getHostingerApi(VPSVirtualMachineApi::class, $params);
        $apiClient->setNameserversV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            vPSV1VirtualMachineNameserversUpdateRequest: (new VPSV1VirtualMachineNameserversUpdateRequest())
                ->setNs1($ns1)
                ->setNs2($ns2),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_BackupRestore(array $params, int $backupId): string
{
    try {
        $apiClient = getHostingerApi(VPSBackupsApi::class, $params);
        $apiClient->restoreBackupV1(
            getHostingerVirtualMachineId($params),
            $backupId,
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SnapshotCreate(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSSnapshotsApi::class, $params);
        $apiClient->createSnapshotV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SnapshotRestore(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSSnapshotsApi::class, $params);
        $apiClient->restoreSnapshotV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SnapshotDelete(array $params): string
{
    try {
        $apiClient = getHostingerApi(VPSSnapshotsApi::class, $params);
        $apiClient->deleteSnapshotV1(getHostingerVirtualMachineId($params));
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_SetPTRRecords(array $params, int $id, string $domain): string
{
    try {
        $apiClient = getHostingerApi(VPSPTRRecordsApi::class, $params);
        $apiClient->createPTRRecordV1(
            virtualMachineId: getHostingerVirtualMachineId($params),
            ipAddressId: $id,
            vPSV1VirtualMachinePTRStoreRequest: (new VPSV1VirtualMachinePTRStoreRequest())
                ->setDomain($domain),
        );
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}

function hostinger_AdminLink(array $params): string
{
    return '<a href="https://hpanel.hostinger.com/vps" target="_blank">hPanel</a>';
}