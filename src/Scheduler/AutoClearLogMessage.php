<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Scheduler;

final readonly class AutoClearLogMessage
{
    public function __construct(public bool $dryRun = false) {}
}
