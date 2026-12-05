<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Enum;

enum AutoClearModeEnum: string
{
    case Full = 'full';
    case Trim = 'trim';
}
