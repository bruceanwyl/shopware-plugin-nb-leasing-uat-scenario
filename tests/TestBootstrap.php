<?php declare(strict_types=1);

require '/var/www/html/vendor/autoload.php';

$pluginRoot = dirname(__DIR__);
$pluginSrc = $pluginRoot . '/src';

spl_autoload_register(static function (string $class) use ($pluginSrc): void {
    if (!str_starts_with($class, 'Nb\\LeasingUatScenario\\')) {
        return;
    }

    if (str_starts_with($class, 'Nb\\LeasingUatScenario\\Tests\\')) {
        return;
    }

    $relative = substr($class, \strlen('Nb\\LeasingUatScenario\\'));
    $path = $pluginSrc . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

spl_autoload_register(static function (string $class) use ($pluginRoot): void {
    if (!str_starts_with($class, 'Nb\\LeasingUatScenario\\Tests\\')) {
        return;
    }

    $relative = substr($class, \strlen('Nb\\LeasingUatScenario\\Tests\\'));
    $path = $pluginRoot . '/tests/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
