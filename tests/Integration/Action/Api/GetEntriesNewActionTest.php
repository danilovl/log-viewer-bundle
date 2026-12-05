<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Tests\Integration\Action\Api;

use Danilovl\LogViewerBundle\Action\Api\GetEntriesNewAction;
use Danilovl\LogViewerBundle\Tests\Mock\KernelTest;

class GetEntriesNewActionTest extends KernelTest
{
    private string $tempLogDir;

    private string $logFile;

    private GetEntriesNewAction $action;

    protected function setUp(): void
    {
        $this->tempLogDir = sys_get_temp_dir() . '/log_viewer_test_' . uniqid();
        mkdir($this->tempLogDir, 0o777, true);

        $this->logFile = $this->tempLogDir . '/test.log';
        file_put_contents($this->logFile, "[2023-01-01 12:00:00] app.DEBUG: Initial line [] []\n");
        clearstatcache(true, $this->logFile);

        $kernelConfig = [
            'sources' => [
                'files' => [$this->logFile]
            ],
            'live_log_page' => [
                'enabled' => true
            ],
            'parser' => [
                'default' => 'monolog'
            ]
        ];

        $this->bootKernel($kernelConfig);

        /** @var GetEntriesNewAction $action */
        $action = $this->container->get(GetEntriesNewAction::class);
        $this->action = $action;
    }

    protected function tearDown(): void
    {
        if (file_exists($this->logFile)) {
            unlink($this->logFile);
        }

        if (is_dir($this->tempLogDir)) {
            rmdir($this->tempLogDir);
        }
    }

    public function testGetEntriesNewWorkflow(): void
    {
        $response = ($this->action)();
        $this->assertEquals(200, $response->getStatusCode());

        $content = (string) $response->getContent();
        $data = $this->decode($content);
        $this->assertCount(0, $data['entries']);

        file_put_contents($this->logFile, "[2023-01-01 12:00:01] app.DEBUG: New error line 2 [] []\n", FILE_APPEND);
        clearstatcache(true, $this->logFile);

        $positions = json_encode($data['positions'], JSON_THROW_ON_ERROR);
        $response = ($this->action)(positions: $positions);
        $content = (string) $response->getContent();
        $data = $this->decode($content);

        $entries = $data['entries'];
        $this->assertCount(1, $entries);
        $this->assertEquals('New error line 2', $entries[0]['message']);

        $positions = json_encode($data['positions'], JSON_THROW_ON_ERROR);
        $response = ($this->action)(positions: $positions);
        $content = (string) $response->getContent();
        $data = $this->decode($content);

        $this->assertCount(0, $data['entries']);
    }

    public function testClientPositionsIsolated(): void
    {
        $response = ($this->action)();
        $content = (string) $response->getContent();
        $initial = $this->decode($content);
        $positions = json_encode($initial['positions'], JSON_THROW_ON_ERROR);

        file_put_contents($this->logFile, "[2023-01-01 12:00:01] app.DEBUG: Isolation test line 2 [] []\n", FILE_APPEND);
        clearstatcache();

        $response2 = ($this->action)();
        $content = (string) $response2->getContent();
        $data2 = $this->decode($content);
        $this->assertCount(0, $data2['entries']);

        $response1 = ($this->action)(positions: $positions);
        $content = (string) $response1->getContent();
        $data1 = $this->decode($content);
        $this->assertCount(1, $data1['entries']);
    }

    /**
     * @return array{entries: array<int, array{message: string}>, positions: array<string, int>}
     */
    private function decode(string $content): array
    {
        /** @var array{entries: array<int, array{message: string}>, positions: array<string, int>} $data */
        $data = json_decode($content, true);

        return $data;
    }
}
