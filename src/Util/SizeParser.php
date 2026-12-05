<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Util;

use InvalidArgumentException;

final class SizeParser
{
    private const array UNITS = [
        'B' => 1,
        'K' => 1_024,
        'KB' => 1_024,
        'M' => 1_048_576,
        'MB' => 1_048_576,
        'G' => 1_073_741_824,
        'GB' => 1_073_741_824,
        'T' => 1_099_511_627_776,
        'TB' => 1_099_511_627_776
    ];

    public static function parse(int|string $size): int
    {
        if (is_int($size)) {
            if ($size < 0) {
                $message = sprintf('Invalid size "%d". Size must not be negative.', $size);

                throw new InvalidArgumentException($message);
            }

            return $size;
        }

        $normalized = strtoupper(trim($size));
        $isMatched = preg_match('~^(\d+(?:\.\d+)?)\s*([KMGT]?B?)$~', $normalized, $matches);

        if ($isMatched !== 1) {
            $message = sprintf('Invalid size "%s". Use bytes or a value like "500K", "100M", "1G".', $size);

            throw new InvalidArgumentException($message);
        }

        $unit = $matches[2] === '' ? 'B' : $matches[2];
        $multiplier = self::UNITS[$unit];
        $value = (float) $matches[1];
        $bytes = $value * $multiplier;

        return (int) $bytes;
    }
}
