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
use Symfony\Component\HttpFoundation\JsonResponse;
use Exception;

readonly class GetEntriesNewAction
{
    public const string WARNING_SOURCE_NOT_READABLE = 'source_not_readable';

    public const string WARNING_SOURCE_FAILED = 'source_failed';

    public function __construct(
        private LogViewer $logViewer,
        private LogSourceManager $logSourceManager
    ) {}

    /**
     * Watcher positions are kept by the client: it sends back the "positions" map
     * returned by the previous call. Without it the call only records the current
     * end of every source, so nothing is stored on the server.
     */
    public function __invoke(
        ?string $levels = null,
        ?string $sourceIds = null,
        ?string $positions = null
    ): JsonResponse {
        /** @var list<LogViewerSource> $sources */
        $sources = $this->logSourceManager->getAllSources();

        if ($sourceIds !== null) {
            $allowedIds = explode(',', $sourceIds);
            $sources = array_filter($sources, static fn (LogViewerSource $source): bool => in_array($source->id, $allowedIds, true));
        }

        $lastPositions = $this->decodePositions($positions);
        $isInitial = $lastPositions === null;

        $filters = $this->createFilters($levels);

        $allEntries = [];
        $warnings = [];
        $newPositions = [];

        foreach ($sources as $source) {
            $id = $source->id;

            if ($source->host === null && is_file($source->path) && !$source->isReadable) {
                $warnings[] = $this->createNotReadableWarning($source);

                continue;
            }

            if (!$source->isValid) {
                continue;
            }

            if ($isInitial || !array_key_exists($id, $lastPositions)) {
                $newPositions[$id] = $source->size;

                continue;
            }

            $lastPosition = $lastPositions[$id];

            if ($source->isEmpty) {
                $newPositions[$id] = 0;

                continue;
            }

            try {
                $result = $this->logViewer->getNewEntries(
                    filePath: $source->path,
                    parserType: $source->parserType,
                    lastPosition: $lastPosition,
                    filters: $filters,
                    host: $source->host
                );

                $newPositions[$id] = $result['position'];

                foreach ($result['entries'] as $entry) {
                    $allEntries[] = $entry->withSourceId($id);
                }
            } catch (Exception $exception) {
                $newPositions[$id] = $lastPosition;

                $warnings[] = [
                    'code' => self::WARNING_SOURCE_FAILED,
                    'sourceId' => $id,
                    'sourceName' => $source->name,
                    'message' => $exception->getMessage()
                ];
            }
        }

        usort($allEntries, static function ($a, $b): int {
            return $b->timestamp <=> $a->timestamp;
        });

        return new JsonResponse([
            'entries' => $allEntries,
            'count' => count($allEntries),
            'positions' => (object) $newPositions,
            'warnings' => $warnings,
            'calculatedAt' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * @return array<string, int>|null
     */
    private function decodePositions(?string $positions): ?array
    {
        if ($positions === null || $positions === '') {
            return null;
        }

        $decoded = json_decode($positions, true);
        if (!is_array($decoded)) {
            return null;
        }

        $result = [];
        foreach ($decoded as $id => $position) {
            if (!is_int($position) || $position < 0) {
                continue;
            }

            $sourceId = (string) $id;
            $result[$sourceId] = $position;
        }

        return $result;
    }

    private function createFilters(?string $levels): LogViewerFilters
    {
        $currentLevels = null;

        if ($levels !== null) {
            $currentLevels = explode(',', $levels);
            $currentLevels = array_map(static function (string $level): string {
                return mb_strtoupper($level);
            }, $currentLevels);
        }

        return LogViewerFilters::fromQueryParams(
            level: null,
            channel: null,
            search: null,
            levels: $currentLevels
        );
    }

    /**
     * @return array{code: string, sourceId: string, sourceName: string, message: string}
     */
    private function createNotReadableWarning(LogViewerSource $source): array
    {
        $message = sprintf('The web server cannot read %s. Check the file owner and permissions.', $source->path);

        return [
            'code' => self::WARNING_SOURCE_NOT_READABLE,
            'sourceId' => $source->id,
            'sourceName' => $source->name,
            'message' => $message
        ];
    }
}
