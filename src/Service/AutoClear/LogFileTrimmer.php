<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Service\AutoClear;

class LogFileTrimmer
{
    private const int CHUNK_SIZE = 1_048_576;

    private const int SEARCH_CHUNK_SIZE = 65_536;

    public function truncate(string $path): ?int
    {
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_EX);
        $isTruncated = ftruncate($handle, 0);
        flock($handle, LOCK_UN);
        fclose($handle);
        clearstatcache(true, $path);

        return $isTruncated ? 0 : null;
    }

    public function removeHead(string $path, int $bytes): ?int
    {
        if ($bytes <= 0) {
            $size = filesize($path);

            return $size === false ? null : $size;
        }

        $handle = @fopen($path, 'r+');
        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_EX);

        $readPosition = $this->findLineStart($handle, $bytes);
        $writePosition = 0;

        while (true) {
            fseek($handle, $readPosition);
            $chunk = fread($handle, self::CHUNK_SIZE);
            if ($chunk === false || $chunk === '') {
                break;
            }

            fseek($handle, $writePosition);
            $written = fwrite($handle, $chunk);
            if ($written === false) {
                break;
            }

            $length = strlen($chunk);
            $readPosition += $length;
            $writePosition += $written;
        }

        fflush($handle);
        $isTruncated = ftruncate($handle, $writePosition);
        flock($handle, LOCK_UN);
        fclose($handle);
        clearstatcache(true, $path);

        return $isTruncated ? $writePosition : null;
    }

    /**
     * @param resource $handle
     */
    private function findLineStart($handle, int $offset): int
    {
        $position = $offset - 1;
        fseek($handle, $position);

        while (true) {
            $chunk = fread($handle, self::SEARCH_CHUNK_SIZE);
            if ($chunk === false || $chunk === '') {
                return $position;
            }

            $newLinePosition = strpos($chunk, "\n");
            if ($newLinePosition !== false) {
                return $position + $newLinePosition + 1;
            }

            $position += strlen($chunk);
        }
    }
}
