<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Command;

use Danilovl\LogViewerBundle\Service\AutoClear\LogAutoCleaner;
use Danilovl\LogViewerBundle\Service\ConfigurationProvider;
use Symfony\Component\Console\Attribute\{
    AsCommand,
    Option
};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'danilovl:log-viewer:auto-clear',
    description: 'Clear or trim log files that exceed the configured size limits.'
)]
final readonly class AutoClearCommand
{
    public function __construct(
        private LogAutoCleaner $logAutoCleaner,
        private ConfigurationProvider $configurationProvider
    ) {}

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Show what would be cleared without modifying files', name: 'dry-run')]
        bool $dryRun = false
    ): int {
        if (empty($this->configurationProvider->autoClearRules)) {
            $output->writeln('No auto clear rules configured.');

            return Command::SUCCESS;
        }

        $results = $this->logAutoCleaner->run($dryRun);

        if (empty($results)) {
            $output->writeln('All log files are within the configured limits.');

            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Rule', 'File', 'Reason', 'Mode', 'Before', 'After', 'Status']);

        $hasFailure = false;
        foreach ($results as $result) {
            $status = $result->success ? 'ok' : 'failed';

            if ($result->dryRun) {
                $status = 'dry-run';
            }

            if (!$result->success) {
                $hasFailure = true;
            }

            $sizeBefore = $this->formatBytes($result->sizeBefore);
            $sizeAfter = $this->formatBytes($result->sizeAfter);

            $table->addRow([
                $result->rule,
                $result->path,
                $result->reason->value,
                $result->mode->value,
                $sizeBefore,
                $sizeAfter,
                $status
            ]);
        }

        $table->render();

        return $hasFailure ? Command::FAILURE : Command::SUCCESS;
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unitIndex = 0;

        while ($value >= 1_024 && $unitIndex < count($units) - 1) {
            $value /= 1_024;
            $unitIndex++;
        }

        return sprintf('%.1f %s', $value, $units[$unitIndex]);
    }
}
