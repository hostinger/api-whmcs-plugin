<?php

/**
 * Loads the module's prefixed vendor/ next to a WHMCS vendor tree the way a
 * WHMCS request does, then makes a real SDK call and uses WHMCS's own
 * libraries. Fails on any fatal error or uncaught exception.
 * (build/build-vendor.sh checks every class in vendor/ is prefixed.)
 *
 * <whmcs-dir> holds vendor/autoload.php: a stand-in from this folder
 * (whmcs-8.13, whmcs-9.1) or an unpacked WHMCS installation.
 * whmcs-first is what WHMCS does: its autoloader and container come first.
 *
 * Run: php tests/load-order/check.php <whmcs-dir> <whmcs-first|module-first>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

[$script, $whmcsDir, $order] = $argv + [null, null, null];
if (!$whmcsDir || !in_array($order, ['whmcs-first', 'module-first'], true)) {
    fwrite(STDERR, "usage: php {$script} <whmcs-dir> <whmcs-first|module-first>\n");
    exit(2);
}

// WHMCS's bundled Illuminate 7.28 raises PHP 8.1 return-type deprecations itself.
error_reporting(E_ALL & ~E_DEPRECATED);

$moduleVendor = realpath(__DIR__ . '/../../modules/servers/hostinger/vendor');
$whmcsAutoload = rtrim($whmcsDir, '/') . '/vendor/autoload.php';

function fail(string $message): never
{
    fwrite(STDERR, "{$message}\n");
    exit(1);
}

// A warning or notice would land in WHMCS pages and JSON responses.
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    fail("PHP warning or notice: {$message} at {$file}:{$line}");
}, E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

/**
 * What WHMCS does before it loads a module: boot its container, which loads
 * its own Psr\Container interface, and use its own Guzzle.
 */
function bootWhmcs(string $autoload): void
{
    require $autoload;

    $container = new Illuminate\Container\Container();
    $container->instance('greeting', 'hello');
    if ($container->get('greeting') !== 'hello' || !$container->has('greeting')) {
        fail("WHMCS's container does not resolve");
    }

    // The 8.13 stand-in has no Guzzle: the one WHMCS 8.13 ships has advisories.
    if (class_exists(GuzzleHttp\Client::class)) {
        new GuzzleHttp\Client();
    }
}

if ($order === 'whmcs-first') {
    bootWhmcs($whmcsAutoload);
    require $moduleVendor . '/autoload.php';
} else {
    require $moduleVendor . '/autoload.php';
    bootWhmcs($whmcsAutoload);
}

// WHMCS code that asks Composer for package versions after the module loaded.
if (!class_exists(Composer\InstalledVersions::class) || !Composer\InstalledVersions::isInstalled('symfony/serializer')) {
    fail('Composer\\InstalledVersions does not load or does not list the module packages');
}

// A real SDK call: prefixed Guzzle, then the SDK's serializer on the response.
$mock = new HostingerWhmcsVendor\GuzzleHttp\Handler\MockHandler([
    new HostingerWhmcsVendor\GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], json_encode([
        ['id' => 11, 'name' => 'nl-srv', 'location' => 'nl', 'city' => 'Amsterdam', 'continent' => 'Europe'],
    ])),
]);
$client = new HostingerWhmcsVendor\GuzzleHttp\Client(['handler' => HostingerWhmcsVendor\GuzzleHttp\HandlerStack::create($mock)]);
$api = new Hostinger\Api\VPSDataCentersApi(Hostinger\Configuration::getDefaultConfiguration()->setAccessToken('token'), $client);
$dataCenters = $api->getDataCenterListV1();
if (($dataCenters[0] ?? null)?->getCity() !== 'Amsterdam') {
    fail('the SDK call did not deserialize its response');
}

// WHMCS's PSR-7 code keeps working after the module loads: real Laminas
// Diactoros, or the 8.13 stand-in's look-alike of it.
$responseClass = class_exists(Laminas\Diactoros\Response::class) ? Laminas\Diactoros\Response::class : LoadOrderFixture\Diactoros\Response::class;
$response = (new $responseClass())->withStatus(201)->withHeader('X-Test', 'yes');
if ($response->getStatusCode() !== 201 || $response->getHeaderLine('X-Test') !== 'yes') {
    fail("WHMCS's PSR-7 response misbehaves");
}
Webmozart\Assert\Assert::stringNotEmpty('whmcs');
if ((string) Symfony\Component\String\u('LoadOrder')->snake() !== 'load_order') {
    fail("WHMCS's symfony/string misbehaves");
}

printf("ok   %s, %s, PHP %s\n", basename(rtrim($whmcsDir, '/')), $order, PHP_VERSION);
