<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Service\AutoClear;

use Danilovl\LogViewerBundle\DTO\{
    AutoClearResult,
    AutoClearRule
};
use Danilovl\LogViewerBundle\Enum\{
    AutoClearModeEnum,
    AutoClearReasonEnum
};
use Danilovl\LogViewerBundle\Event\LogViewerAutoClearEvent;
use Danilovl\LogViewerBundle\Service\ConfigurationProvider;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class LogAutoCleaner
{
    public function __construct(
        private ConfigurationProvider $configurationProvider,
        private LogFileTrimmer $logFileTrimmer,
        private EventDispatcherInterface $eventDispatcher
    ) {}

    /**
     * @return AutoClearResult[]
     */
    public function run(bool $dryRun = false): array
    {
        $results = [];
        $rules = $this->configurationProvider->getAutoClearRules();

        foreach ($rules as $rule) {
            $ruleResults = $this->processRule($rule, $dryRun);
            $results = array_merge($results, $ruleResults);
        }

        return $results;
    }

    /**
     * @return AutoClearResult[]
     */
    public function processRule(AutoClearRule $rule, bool $dryRun = false): array
    {
        $paths = $this->collectFiles($rule);
        $sizes = $this->getSizes($paths);

        $results = [];

        if ($rule->maxFileSize !== null) {
            foreach ($sizes as $path => $size) {
                if ($size <= $rule->maxFileSize) {
                    continue;
                }

                $bytesToRemove = $rule->mode === AutoClearModeEnum::Full ? $size : $size - $rule->getKeepSize();
                $result = $this->clear($rule, $path, AutoClearReasonEnum::MaxFileSize, $size, $bytesToRemove, $dryRun);
                if ($result === null) {
                    continue;
                }

                $results[] = $result;
                $sizes[$path] = $result->sizeAfter;
            }
        }

        if ($rule->maxTotalSize === null) {
            return $results;
        }

        $totalSize = array_sum($sizes);
        $excess = $totalSize - $rule->maxTotalSize;
        if ($excess <= 0) {
            return $results;
        }

        $oldestFirstPaths = $this->sortByModificationTime(array_keys($sizes));

        foreach ($oldestFirstPaths as $path) {
            if ($excess <= 0) {
                break;
            }

            $size = $sizes[$path];
            if ($size === 0) {
                continue;
            }

            $bytesToRemove = $rule->mode === AutoClearModeEnum::Full ? $size : min($excess, $size);
            $result = $this->clear($rule, $path, AutoClearReasonEnum::MaxTotalSize, $size, $bytesToRemove, $dryRun);
            if ($result === null) {
                continue;
            }

            $results[] = $result;
            $sizes[$path] = $result->sizeAfter;
            $excess -= $result->getFreedBytes();
        }

        return $results;
    }

    /**
     * @return string[]
     */
    public function collectFiles(AutoClearRule $rule): array
    {
        $paths = [];

        foreach ($rule->files as $file) {
            $realPath = realpath($file);
            if ($realPath === false || !is_file($realPath)) {
                continue;
            }

            $paths[$realPath] = $realPath;
        }

        $dirs = array_filter($rule->dirs, static function (string $dir): bool {
            return is_dir($dir) && is_readable($dir);
        });

        if (!empty($dirs)) {
            $finder = new Finder;
            $finder->files()->in($dirs)->name($rule->patterns)->ignoreUnreadableDirs();

            foreach ($finder as $file) {
                $realPath = $file->getRealPath();
                if ($realPath === false) {
                    continue;
                }

                $paths[$realPath] = $realPath;
            }
        }

        $result = [];
        foreach ($paths as $path) {
            $isIgnored = $this->isIgnored($path, $rule->ignore);
            if ($isIgnored) {
                continue;
            }

            $result[] = $path;
        }

        return $result;
    }

    private function clear(
        AutoClearRule $rule,
        string $path,
        AutoClearReasonEnum $reason,
        int $size,
        int $bytesToRemove,
        bool $dryRun
    ): ?AutoClearResult {
        if ($bytesToRemove <= 0) {
            return null;
        }

        $event = new LogViewerAutoClearEvent($rule, $path, $reason, $size, $bytesToRemove);
        $this->eventDispatcher->dispatch($event);

        if ($event->isPropagationStopped()) {
            return null;
        }

        $sizeAfter = max(0, $size - $bytesToRemove);

        if (!$dryRun) {
            $sizeAfter = $this->modify($path, $size, $bytesToRemove);
        }

        $success = $sizeAfter !== null;
        $sizeAfter ??= $size;

        return new AutoClearResult(
            rule: $rule->name,
            path: $path,
            mode: $rule->mode,
            reason: $reason,
            sizeBefore: $size,
            sizeAfter: $sizeAfter,
            success: $success,
            dryRun: $dryRun
        );
    }

    private function modify(string $path, int $size, int $bytesToRemove): ?int
    {
        if (!is_writable($path)) {
            return null;
        }

        if ($bytesToRemove >= $size) {
            return $this->logFileTrimmer->truncate($path);
        }

        return $this->logFileTrimmer->removeHead($path, $bytesToRemove);
    }

    /**
     * @param string[] $paths
     * @return array<string, int>
     */
    private function getSizes(array $paths): array
    {
        $sizes = [];

        foreach ($paths as $path) {
            $size = @filesize($path);
            if ($size === false) {
                continue;
            }

            $sizes[$path] = $size;
        }

        return $sizes;
    }

    /**
     * @param string[] $paths
     * @return string[]
     */
    private function sortByModificationTime(array $paths): array
    {
        $modificationTimes = [];

        foreach ($paths as $path) {
            $modificationTime = @filemtime($path);
            $modificationTimes[$path] = $modificationTime === false ? 0 : $modificationTime;
        }

        asort($modificationTimes);

        return array_keys($modificationTimes);
    }

    /**
     * @param string[] $ignore
     */
    private function isIgnored(string $path, array $ignore): bool
    {
        foreach ($ignore as $item) {
            if ($path === $item || basename($path) === $item) {
                return true;
            }

            $realItem = realpath($item);
            if ($realItem === false) {
                continue;
            }

            $dirPrefix = rtrim($realItem, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if ($path === $realItem || str_starts_with($path, $dirPrefix)) {
                return true;
            }
        }

        return false;
    }
}
