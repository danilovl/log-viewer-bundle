<?php declare(strict_types=1);

require '/demo/app/vendor/autoload.php';
require __DIR__ . '/../src/DemoKernel.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . $path)) {
    return false;
}

$kernel = new DemoKernel('prod', false);
$request = Symfony\Component\HttpFoundation\Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
