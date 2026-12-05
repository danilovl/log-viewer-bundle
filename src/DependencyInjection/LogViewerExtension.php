<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\DependencyInjection;

use Danilovl\LogViewerBundle\Util\IntervalParser;
use Danilovl\LogViewerBundle\DTO\{
    RemoteHost
};
use Danilovl\LogViewerBundle\Interfaces\LogInterfaceParser;
use Danilovl\LogViewerBundle\Parser\CompositeLogParser;
use Danilovl\LogViewerBundle\Parser\Reader\{
    LogViewer,
    RemoteLogReader,
    LogSourceManager
};
use Danilovl\LogViewerBundle\Scheduler\{
    AutoClearLogMessageHandler,
    AutoClearScheduleProvider
};
use Danilovl\LogViewerBundle\Service\ConfigurationProvider;
use Cron\CronExpression;
use LogicException;
use Symfony\Component\Cache\Adapter\FilesystemTagAwareAdapter;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\{
    ContainerBuilder,
    Reference
};
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class LogViewerExtension extends Extension
{
    /**
     * @param array<string, mixed> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration;
        $config = $this->processConfiguration($configuration, $configs);

        $configDirectory = __DIR__ . '/../Resources/config';
        $fileLocator = new FileLocator($configDirectory);
        $loader = new YamlFileLoader($container, $fileLocator);
        $loader->load('services.yaml');

        $sources = $config['sources'];
        $dashboardPage = $config['dashboard_page'];
        $logPage = $config['log_page'];

        $apiPrefix = $config['api_prefix'];

        $container->setParameter('danilovl_log_viewer.api_prefix', $apiPrefix);
        $container->setParameter('danilovl_log_viewer.dashboard_page.statistic_enabled', $dashboardPage['statistic_enabled']);
        $container->setParameter('danilovl_log_viewer.log_page.statistic_enabled', $logPage['statistic_enabled']);
        $container->setParameter('danilovl_log_viewer.sources.max_file_size', $sources['max_file_size']);

        /** @var list<array{
         *     name: string,
         *     type: string,
         *     host: string,
         *     port: int,
         *     user?: string,
         *     password?: string,
         *     ssh_key?: string,
         *     max_file_size?: int,
         *     dirs: string[],
         *     files: string[],
         *     ignore: string[]
         * }> $remoteHostsConfig
         */
        $remoteHostsConfig = $sources['remote_hosts'];

        $remoteHosts = [];

        if (!empty($remoteHostsConfig)) {
            $remoteHosts = array_map(static fn (array $config): RemoteHost => RemoteHost::fromArray($config), $remoteHostsConfig);
        }

        if (empty($remoteHosts)) {
            $container->removeDefinition(RemoteLogReader::class);
        }

        $container
            ->registerForAutoconfiguration(LogInterfaceParser::class)
            ->addTag('danilovl.log_viewer.parser');

        $container
            ->register(ConfigurationProvider::class, ConfigurationProvider::class)
            ->setArguments($this->getConfigurationProviderArguments($config, $remoteHosts));

        $parsersArgument = new TaggedIteratorArgument('danilovl.log_viewer.parser');
        $compositeLogParserDefinition = $container->register(CompositeLogParser::class);
        $compositeLogParserDefinition->setArgument('$parsers', $parsersArgument);
        $compositeLogParserDefinition->setAutowired(true);
        $compositeLogParserDefinition->setAutoconfigured(true);

        $cacheId = 'danilovl.log_viewer.cache';
        $hasTagAwareCache = $container->has(TagAwareCacheInterface::class);
        $hasTaggableCache = $container->has('cache.app.taggable');
        $hasTagAwareCacheAlias = $container->hasAlias(TagAwareCacheInterface::class);
        if ($hasTagAwareCache || $hasTagAwareCacheAlias) {
            $container->setAlias($cacheId, TagAwareCacheInterface::class);
        } elseif ($hasTaggableCache) {
            $container->setAlias($cacheId, 'cache.app.taggable');
        } else {
            $container
                ->register($cacheId, FilesystemTagAwareAdapter::class)
                ->setArguments(['danilovl_log_viewer', 0, '%kernel.cache_dir%/danilovl_log_viewer'])
                ->setPublic(false);
        }

        $container
            ->getDefinition(LogSourceManager::class)
            ->setArgument('$cache', new Reference($cacheId));

        $container
            ->getDefinition(LogViewer::class)
            ->setArgument('$cache', new Reference($cacheId));

        /** @var array{enabled: bool, cron: string|null} $autoClear */
        $autoClear = $config['auto_clear'];
        $this->registerAutoClearScheduler($autoClear, $container);
    }

    /**
     * @param array{enabled: bool, cron: string|null} $autoClear
     */
    private function registerAutoClearScheduler(array $autoClear, ContainerBuilder $container): void
    {
        if (!$autoClear['enabled']) {
            return;
        }

        $isSchedulerInstalled = interface_exists(ScheduleProviderInterface::class);
        if (!$isSchedulerInstalled) {
            throw new LogicException('Log viewer auto clear requires symfony/scheduler. Run "composer require symfony/scheduler".');
        }

        $isCronInstalled = class_exists(CronExpression::class);
        if ($autoClear['cron'] !== null && !$isCronInstalled) {
            throw new LogicException('Log viewer auto clear "cron" option requires dragonmantank/cron-expression. Run "composer require dragonmantank/cron-expression".');
        }

        $container
            ->register(AutoClearScheduleProvider::class, AutoClearScheduleProvider::class)
            ->setAutowired(true)
            ->setAutoconfigured(true);

        $container
            ->register(AutoClearLogMessageHandler::class, AutoClearLogMessageHandler::class)
            ->setAutowired(true)
            ->setAutoconfigured(true);
    }

    /**
     * @param array{
     *     mode: string,
     *     rules: array<int, array{
     *         name: string,
     *         mode: string|null,
     *         dirs: string[],
     *         files: string[],
     *         patterns: string[],
     *         ignore: string[],
     *         max_file_size: int|null,
     *         max_total_size: int|null,
     *         keep_size: int|null
     *     }>
     * } $autoClear
     * @return array<int, array{
     *     name: string,
     *     mode: string,
     *     dirs: string[],
     *     files: string[],
     *     patterns: string[],
     *     ignore: string[],
     *     max_file_size: int|null,
     *     max_total_size: int|null,
     *     keep_size: int|null
     * }>
     */
    private function getAutoClearRules(array $autoClear): array
    {
        $defaultMode = $autoClear['mode'];

        return array_map(static function (array $rule) use ($defaultMode): array {
            $rule['mode'] ??= $defaultMode;

            return $rule;
        }, $autoClear['rules']);
    }

    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }

    /**
     * @param array<string, mixed> $config
     * @param RemoteHost[] $remoteHosts
     * @return array<string, mixed>
     */
    private function getConfigurationProviderArguments(array $config, array $remoteHosts): array
    {
        /** @var array<string, mixed> $sources */
        $sources = $config['sources'];
        /** @var array<string, mixed> $parser */
        $parser = $config['parser'];
        /** @var array<string, mixed> $cache */
        $cache = $config['cache'];
        /** @var array<string, mixed> $dashboardPage */
        $dashboardPage = $config['dashboard_page'];
        /** @var array<string, mixed> $liveLogPage */
        $liveLogPage = $config['live_log_page'];

        /** @var array<string, mixed> $logPage */
        $logPage = $config['log_page'];
        /** @var array<string, mixed> $ai */
        $ai = $config['ai'];
        /** @var array{rules: array<int, array{name: string, levels: string[], contains: string[], channels: string[]}>, enabled: bool} $notifier */
        $notifier = $config['notifier'];

        $notifierRules = array_map(static function (array $rule): array {
            return [
                'name' => $rule['name'],
                'levels' => $rule['levels'],
                'contains' => $rule['contains'],
                'channels' => $rule['channels'],
            ];
        }, $notifier['rules']);

        /** @var array{
         *     enabled: bool,
         *     frequency: string,
         *     cron: string|null,
         *     mode: string,
         *     rules: array<int, array{
         *         name: string,
         *         mode: string|null,
         *         dirs: string[],
         *         files: string[],
         *         patterns: string[],
         *         ignore: string[],
         *         max_file_size: int|null,
         *         max_total_size: int|null,
         *         keep_size: int|null
         *     }>
         * } $autoClear
         */
        $autoClear = $config['auto_clear'];
        $autoClearRules = $this->getAutoClearRules($autoClear);

        /** @var string $cacheStatisticInterval */
        $cacheStatisticInterval = $cache['statistic_interval'];
        /** @var string $dashboardPageAutoRefreshInterval */
        $dashboardPageAutoRefreshInterval = $dashboardPage['auto_refresh_interval'];
        /** @var string $liveLogPageInterval */
        $liveLogPageInterval = $liveLogPage['interval'];
        /** @var string $logPageAutoRefreshInterval */
        $logPageAutoRefreshInterval = $logPage['auto_refresh_interval'];

        return [
            '$sourceDirs' => $sources['dirs'],
            '$sourceFiles' => $sources['files'],
            '$sourceIgnore' => $sources['ignore'],
            '$sourceMaxFileSize' => $sources['max_file_size'],
            '$sourceAllowDelete' => $sources['allow_delete'],
            '$sourceAllowDownload' => $sources['allow_download'],
            '$parserDefault' => $parser['default'],
            '$parserOverrides' => $parser['overrides'],
            '$parserGoEnabled' => $parser['go_enabled'],
            '$parserGoBinaryPath' => $parser['go_binary_path'],
            '$cacheParserDetectEnabled' => $cache['parser_detect_enabled'],
            '$cacheStatisticEnabled' => $cache['statistic_enabled'],
            '$cacheStatisticInterval' => IntervalParser::parse($cacheStatisticInterval),
            '$dashboardPageStatisticEnabled' => $dashboardPage['statistic_enabled'],
            '$dashboardPageAutoRefreshEnabled' => $dashboardPage['auto_refresh_enabled'],
            '$dashboardPageAutoRefreshInterval' => IntervalParser::parse($dashboardPageAutoRefreshInterval),
            '$dashboardPageAutoRefreshShowCountdown' => $dashboardPage['auto_refresh_show_countdown'],
            '$liveLogPageEnabled' => $liveLogPage['enabled'],
            '$liveLogPageInterval' => IntervalParser::parse($liveLogPageInterval),
            '$logPageStatisticEnabled' => $logPage['statistic_enabled'],
            '$logPageAutoRefreshEnabled' => $logPage['auto_refresh_enabled'],
            '$logPageAutoRefreshInterval' => IntervalParser::parse($logPageAutoRefreshInterval),
            '$logPageAutoRefreshShowCountdown' => $logPage['auto_refresh_show_countdown'],
            '$logPageLimit' => $logPage['limit'],
            '$aiButtonLevels' => $ai['button_levels'],
            '$aiChats' => $ai['chats'],
            '$apiPrefix' => $config['api_prefix'],
            '$encoreBuildName' => $config['encore_build_name'],
            '$sourceRemoteHosts' => $remoteHosts,
            '$notifierEnabled' => $notifier['enabled'],
            '$notifierRules' => $notifierRules,
            '$autoClearEnabled' => $autoClear['enabled'],
            '$autoClearFrequency' => $autoClear['frequency'],
            '$autoClearCron' => $autoClear['cron'],
            '$autoClearRules' => $autoClearRules
        ];
    }
}
