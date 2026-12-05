<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\DTO;

use Danilovl\LogViewerBundle\Enum\{
    AutoClearModeEnum,
    AutoClearReasonEnum
};

final readonly class AutoClearResult
{
    public function __construct(
        public string $rule,
        public string $path,
        public AutoClearModeEnum $mode,
        public AutoClearReasonEnum $reason,
        public int $sizeBefore,
        public int $sizeAfter,
        public bool $success,
        public bool $dryRun
    ) {}

    public function getFreedBytes(): int
    {
        return max(0, $this->sizeBefore - $this->sizeAfter);
    }
}
