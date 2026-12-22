<?php
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUnused */
/** @noinspection PhpUndefinedFunctionInspection */

declare(strict_types=1);

use WHMCS\Database\Capsule;

function hostinger_UpdateServerDetails(array $params): string
{
    try {
        getHostingerServerDetails($params, force: true);
    } catch (Throwable $e) {
        logHostingerError(__FUNCTION__, $params, $e);

        return extractErrorFromThrowable($e);
    }

    return 'success';
}