<?php

/**
 * Loads the module's vendor/autoload.php and an Illuminate Container install
 * in the order given, then uses the container and the module's SDK, the way a
 * WHMCS request does. Fails on any fatal error or uncaught exception.
 *
 * Run: php tests/load-order/check.php <illuminate-dir> <module-first|illuminate-first>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

[$script, $illuminateDir, $order] = $argv + [null, null, null];
if (!$illuminateDir || !in_array($order, ['module-first', 'illuminate-first'], true)) {
    fwrite(STDERR, "usage: php {$script} <illuminate-dir> <module-first|illuminate-first>\n");
    exit(2);
}

// Illuminate 7.28 itself raises PHP 8.1 return-type deprecations; WHMCS ships it that way.
error_reporting(E_ALL & ~E_DEPRECATED);

$moduleAutoload = __DIR__ . '/../../modules/servers/hostinger/vendor/autoload.php';
$illuminateAutoload = rtrim($illuminateDir, '/') . '/vendor/autoload.php';

foreach ($order === 'module-first' ? [$moduleAutoload, $illuminateAutoload] : [$illuminateAutoload, $moduleAutoload] as $autoload) {
    require $autoload;
}

$container = new Illuminate\Container\Container();
$container->singleton('greeting', fn () => 'hello');
if (!$container instanceof Psr\Container\ContainerInterface || $container->get('greeting') !== 'hello' || !$container->has('greeting')) {
    fwrite(STDERR, "container does not resolve through the PSR-11 interface\n");
    exit(1);
}

$api = new Hostinger\Api\VPSVirtualMachineApi(Hostinger\Configuration::getDefaultConfiguration());
$vm = Hostinger\ObjectSerializer::getSerializer()->deserialize('{"id":1,"state":"running"}', Hostinger\Model\VPSV1VirtualMachineVirtualMachineResource::class, 'json');
if ($vm->getState() !== 'running') {
    fwrite(STDERR, "SDK serializer failed after loading the container\n");
    exit(1);
}

$psr = (new ReflectionClass(Psr\Container\ContainerInterface::class))->getFileName();
printf("ok   %s, %s, %s loaded from %s\n", basename($illuminateDir), $order, Composer\InstalledVersions::getPrettyVersion('illuminate/container') ?? 'container', $psr);
