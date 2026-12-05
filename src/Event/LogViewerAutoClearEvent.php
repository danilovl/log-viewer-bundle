<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Event;

use Danilovl\LogViewerBundle\DTO\AutoClearRule;
use Danilovl\LogViewerBundle\Enum\AutoClearReasonEnum;
use Symfony\Contracts\EventDispatcher\Event;

final class LogViewerAutoClearEvent extends Event
{
    public function __construct(
        public readonly AutoClearRule $rule,
        public readonly string $path,
        public readonly AutoClearReasonEnum $reason,
        public readonly int $size,
        public readonly int $bytesToRemove
    ) {}
}
