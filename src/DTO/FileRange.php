<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\DTO;

/**
 * Byte range [start, end) of a log file; a null end means up to the end of the file.
 */
final readonly class FileRange
{
    public function __construct(
        public int $start,
        public ?int $end
    ) {}
}
