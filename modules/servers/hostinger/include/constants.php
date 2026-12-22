<?php

declare(strict_types=1);

const HOSTINGER_CONFIG_LABEL_PLAN = 'Plan';
const HOSTINGER_CONFIG_LABEL_DATACENTER = 'Datacenter';
const HOSTINGER_CONFIG_LABEL_OS = 'Operating System';

// service parameters
const HOSTINGER_PARAMETER_SUBSCRIPTION_ID = 'subscription_id';
const HOSTINGER_PARAMETER_ACTIONS_LOCK = 'actions_lock';
const HOSTINGER_PARAMETER_LAST_UPDATE = 'last_update';
const HOSTINGER_PARAMETER_TEMPLATE_ID = 'vps_template_id';
const HOSTINGER_PARAMETER_DATA_CENTER_ID = 'vps_data_center_id';

// vendor/ is not in git: it ships only in the release zip.
const HOSTINGER_MISSING_VENDOR_ERROR = 'The Hostinger module is incomplete: modules/servers/hostinger/vendor/ is missing. Download hostinger-whmcs-module.zip from https://github.com/hostinger/api-whmcs-plugin/releases/latest and upload its contents to your WHMCS root directory.';

// The trailing window of getMetricsV2(..., 'monthly'), in seconds.
const HOSTINGER_HOURLY_METRICS_WINDOW = 30 * 86400;
