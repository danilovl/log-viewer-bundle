<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Action\Api;

use Danilovl\LogViewerBundle\DTO\{
    LogViewerSource,
    LogViewerFilters
};
use Danilovl\LogViewerBundle\Parser\Reader\{
    LogViewer,
    LogSourceManager
};
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    RequestStack
};
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Exception;

readonly class GetEntriesNewAction
{
    public const string WARNING_CACHE_NOT_WRITABLE = 'cache_not_writable';

    public const string WARNING_SOURCE_FAILED = 'source_failed';

    public function __construct(
        private LogViewer $logViewer,
        private LogSourceManager $logSourceManager,
        private RequestStack $requestStack,
        private ?TokenStorageInterface $tokenStorage = null
    ) {}

    public function __invoke(?string $levels = null, ?string $sourceIds = null): JsonResponse
    {
        /** @var list<LogViewerSource> $sources */
        $sources = $this->logSourceManager->getAllSources();

        if ($sourceIds !== null) {
            $allowedIds = explode(',', $sourceIds);
            $sources = array_filter($sources, static fn (LogViewerSource $source): bool => in_array($source->id, $allowedIds, true));
        }

        $userIdentifier = $this->tokenStorage?->getToken()?->getUser()?->getUserIdentifier();
        if (empty($userIdentifier)) {
            $userIdentifier = $this->requestStack->getSession()->getId();
        }

        if (empty($userIdentifier)) {
            $userIdentifier = 'anonymous';
        }

        $lastPositions = $this->logViewer->loadWatcherPositions($userIdentifier);
        if (empty($lastPositions)) {
            $lastPositions = [];
            foreach ($sources as $source) {
                if (!$source->isValid || $source->isEmpty) {
                    continue;
                }
                $id = $source->id;
                $lastPositions[$id] = (int) $source->size;
            }
            $isSaved = $this->logViewer->saveWatcherPositions($lastPositions, $userIdentifier);
            $warnings = $isSaved ? [] : [$this->createCacheWarning()];

            return new JsonResponse([
                'entries' => [],
                'count' => 0,
                'warnings' => $warnings,
                'calculatedAt' => date('Y-m-d H:i:s')
            ]);
        }

        $allEntries = [];
        $warnings = [];
        $positions = $lastPositions;

        foreach ($sources as $source) {
            if (!$source->isValid || $source->isEmpty) {
                continue;
            }

            if ($levels !== null) {
                $currentLevels = explode(',', $levels);
                $currentLevels = array_map(static function (string $level): string {
                    return mb_strtoupper($level);
                }, $currentLevels);
            } else {
                $currentLevels = null;
            }

            $logViewerFilters = LogViewerFilters::fromQueryParams(
                level: null,
                channel: null,
                search: null,
                levels: $currentLevels
            );
            $id = $source->id;

            $lastPosition = $lastPositions[$id] ?? 0;
            if ($lastPosition === 0) {
                $id = $source->id;
                $positions[$id] = (int) $source->size;

                continue;
            }

            try {
                $result = $this->logViewer->getNewEntries(
                    filePath: $source->path,
                    parserType: $source->parserType,
                    lastPosition: $lastPosition,
                    filters: $logViewerFilters,
                    host: $source->host
                );
                $id = $source->id;

                $positions[$id] = $result['position'];

                foreach ($result['entries'] as $entry) {
                    $allEntries[] = $entry->withSourceId($source->id);
                }
            } catch (Exception $exception) {
                $warnings[] = [
                    'code' => self::WARNING_SOURCE_FAILED,
                    'sourceId' => $source->id,
                    'sourceName' => $source->name,
                    'message' => $exception->getMessage()
                ];
            }
        }

        $isSaved = $this->logViewer->saveWatcherPositions($positions, $userIdentifier);
        if (!$isSaved) {
            $warnings[] = $this->createCacheWarning();
        }

        usort($allEntries, static function ($a, $b): int {
            return $b->timestamp <=> $a->timestamp;
        });

        return new JsonResponse([
            'entries' => $allEntries,
            'count' => count($allEntries),
            'warnings' => $warnings,
            'calculatedAt' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * @return array{code: string, sourceId: null, sourceName: null, message: string}
     */
    private function createCacheWarning(): array
    {
        return [
            'code' => self::WARNING_CACHE_NOT_WRITABLE,
            'sourceId' => null,
            'sourceName' => null,
            'message' => 'Live watcher positions could not be saved: the log viewer cache is not writable.'
        ];
    }
}
