<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Scheduler;

use Danilovl\LogViewerBundle\DTO\AutoClearResult;
use Danilovl\LogViewerBundle\Service\AutoClear\LogAutoCleaner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
readonly class AutoClearLogMessageHandler
{
    public function __construct(private LogAutoCleaner $logAutoCleaner) {}

    /**
     * @return AutoClearResult[]
     */
    public function __invoke(AutoClearLogMessage $message): array
    {
        return $this->logAutoCleaner->run($message->dryRun);
    }
}
