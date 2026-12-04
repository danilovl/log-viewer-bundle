<?php declare(strict_types=1);

use Danilovl\LogViewerBundle\LogViewerBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class DemoKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle, new TwigBundle, new LogViewerBundle];
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'demo',
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.native'],
            'php_errors' => ['log' => false],
        ]);

        $log = '/srv/shop/var/log';
        $container->extension('danilovl_log_viewer', [
            'sources' => [
                'dirs' => [$log, '/var/log/nginx', '/var/log/mysql', '/var/log/supervisor'],
                'files' => ['/var/log/php8.5-fpm.log'],
                'allow_delete' => true,
                'allow_download' => true,
            ],
            'parser' => [
                'overrides' => [
                    $log . '/doctrine.log' => 'doctrine',
                    $log . '/php_errors.log' => 'php',
                    $log . '/api.json.log' => 'json',
                    '/var/log/nginx/access.log' => 'nginx',
                    '/var/log/nginx/error.log' => 'nginx_error',
                    '/var/log/mysql/error.log' => 'mysql',
                    '/var/log/supervisor/supervisord.log' => 'supervisord',
                    '/var/log/php8.5-fpm.log' => 'syslog-modern',
                ],
            ],
            'cache' => ['statistic_enabled' => false],
            'dashboard_page' => ['statistic_enabled' => true],
            'live_log_page' => ['enabled' => true, 'interval' => '2 sec'],
            'log_page' => ['statistic_enabled' => true, 'limit' => 10],
            'ai' => [
                'button_levels' => ['emergency', 'alert', 'critical', 'error'],
            ],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('/app/src/Resources/config/routing.yaml');
    }

    public function getProjectDir(): string
    {
        return '/demo/app';
    }

    public function getCacheDir(): string
    {
        return '/tmp/demo-cache';
    }

    public function getLogDir(): string
    {
        return '/tmp/demo-log';
    }
}
