<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Tests\Unit\Action\Api;

use Danilovl\LogViewerBundle\Action\Api\GetEntriesNewAction;
use Danilovl\LogViewerBundle\DTO\LogViewerSource;
use Danilovl\LogViewerBundle\Parser\Reader\{
    LogViewer,
    LogSourceManager
};
use PHPUnit\Framework\MockObject\{
    MockObject,
    Stub
};
use PHPUnit\Framework\TestCase;
use RuntimeException;

class GetEntriesNewActionTest extends TestCase
{
    /** @var MockObject&LogViewer $logViewer */
    private LogViewer $logViewer;

    /** @var Stub&LogSourceManager $logSourceManager */
    private LogSourceManager $logSourceManager;

    private GetEntriesNewAction $action;

    protected function setUp(): void
    {
        /** @var MockObject&LogViewer $logViewer */
        $logViewer = $this->createMock(LogViewer::class);
        $this->logViewer = $logViewer;

        /** @var Stub&LogSourceManager $logSourceManager */
        $logSourceManager = $this->createStub(LogSourceManager::class);
        $this->logSourceManager = $logSourceManager;

        $this->action = new GetEntriesNewAction(
            logViewer: $this->logViewer,
            logSourceManager: $this->logSourceManager
        );
    }

    public function testInitialCallReturnsSizes(): void
    {
        $source = $this->createSource(id: 'app-id', size: 120);
        $this->logSourceManager->method('getAllSources')->willReturn([$source]);

        $this->logViewer->expects($this->never())->method('getNewEntries');

        $response = $this->action->__invoke();
        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame([], $data['entries']);
        $this->assertSame(['app-id' => 120], $data['positions']);
        $this->assertSame([], $data['warnings']);
    }

    public function testReadsFromClientPositions(): void
    {
        $source = $this->createSource(id: 'app-id', size: 200);
        $this->logSourceManager->method('getAllSources')->willReturn([$source]);

        $this->logViewer
            ->expects($this->once())
            ->method('getNewEntries')
            ->with('/var/log/app-id.log', null, 120)
            ->willReturn(['entries' => [], 'position' => 200]);

        $response = $this->action->__invoke(positions: '{"app-id":120}');
        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame(['app-id' => 200], $data['positions']);
    }

    public function testNewSourceIsInitialized(): void
    {
        $known = $this->createSource(id: 'known', size: 50);
        $added = $this->createSource(id: 'added', size: 300);
        $this->logSourceManager->method('getAllSources')->willReturn([$known, $added]);

        $this->logViewer
            ->expects($this->once())
            ->method('getNewEntries')
            ->willReturn(['entries' => [], 'position' => 50]);

        $response = $this->action->__invoke(positions: '{"known":50}');
        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame(['known' => 50, 'added' => 300], $data['positions']);
    }

    public function testInvalidPositionsAreTreatedAsInitial(): void
    {
        $source = $this->createSource(id: 'app-id', size: 10);
        $this->logSourceManager->method('getAllSources')->willReturn([$source]);

        $this->logViewer->expects($this->never())->method('getNewEntries');

        $response = $this->action->__invoke(positions: 'not-json');
        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame(['app-id' => 10], $data['positions']);
    }

    public function testWarningWhenSourceIsNotReadable(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'log_viewer_unreadable_');
        $this->assertIsString($path);

        $unreadable = $this->createSource(id: 'locked', size: 0, path: $path, isValid: false, isReadable: false);
        $readable = $this->createSource(id: 'app-id', size: 100);
        $this->logSourceManager->method('getAllSources')->willReturn([$unreadable, $readable]);

        $this->logViewer
            ->expects($this->once())
            ->method('getNewEntries')
            ->willReturn(['entries' => [], 'position' => 150]);

        $response = $this->action->__invoke(positions: '{"app-id":100}');
        unlink($path);

        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame(['app-id' => 150], $data['positions']);
        $this->assertCount(1, $data['warnings']);
        $this->assertSame(GetEntriesNewAction::WARNING_SOURCE_NOT_READABLE, $data['warnings'][0]['code']);
        $this->assertSame('locked', $data['warnings'][0]['sourceId']);
    }

    public function testWarningWhenSourceFails(): void
    {
        $source = $this->createSource(id: 'broken-id', size: 100);
        $this->logSourceManager->method('getAllSources')->willReturn([$source]);

        $exception = new RuntimeException('Go parser error: boom');
        $this->logViewer
            ->expects($this->once())
            ->method('getNewEntries')
            ->willThrowException($exception);

        $response = $this->action->__invoke(positions: '{"broken-id":50}');
        $content = $response->getContent();
        $data = $this->decodeResponse($content);

        $this->assertSame([], $data['entries']);
        $this->assertSame(['broken-id' => 50], $data['positions']);
        $this->assertCount(1, $data['warnings']);
        $this->assertSame(GetEntriesNewAction::WARNING_SOURCE_FAILED, $data['warnings'][0]['code']);
        $this->assertSame('broken-id', $data['warnings'][0]['sourceId']);
        $this->assertSame('broken-id.log', $data['warnings'][0]['sourceName']);
        $this->assertSame('Go parser error: boom', $data['warnings'][0]['message']);
    }

    private function createSource(
        string $id,
        int $size,
        ?string $path = null,
        bool $isValid = true,
        bool $isReadable = true
    ): LogViewerSource {
        $name = $id . '.log';
        $defaultPath = '/var/log/' . $name;

        return new LogViewerSource(
            id: $id,
            name: $name,
            path: $path ?? $defaultPath,
            host: null,
            parserType: null,
            isValid: $isValid,
            isEmpty: $size === 0,
            isTooLarge: false,
            canDelete: false,
            isDeletable: false,
            canDownload: false,
            isDownloadable: false,
            isReadable: $isReadable,
            size: $size,
            modified: '2026-12-04 10:00:00'
        );
    }

    /**
     * @return array{entries: list<mixed>, positions: array<string, int>, warnings: list<array{code: string, sourceId: ?string, sourceName: ?string, message: string}>}
     */
    private function decodeResponse(string|false $content): array
    {
        $json = (string) $content;

        /** @var array{entries: list<mixed>, positions: array<string, int>, warnings: list<array{code: string, sourceId: ?string, sourceName: ?string, message: string}>} $data */
        $data = json_decode($json, true);

        return $data;
    }
}
