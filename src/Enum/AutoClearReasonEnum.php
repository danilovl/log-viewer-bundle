<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Enum;

enum AutoClearReasonEnum: string
{
    case MaxFileSize = 'max_file_size';
    case MaxTotalSize = 'max_total_size';
}
