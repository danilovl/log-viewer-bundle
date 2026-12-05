<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\DTO;

use Danilovl\LogViewerBundle\Enum\AutoClearModeEnum;

final readonly class AutoClearRule
{
    /**
     * @param string[] $dirs
     * @param string[] $files
     * @param string[] $patterns
     * @param string[] $ignore
     */
    public function __construct(
        public string $name,
        public AutoClearModeEnum $mode,
        public array $dirs,
        public array $files,
        public array $patterns,
        public array $ignore,
        public ?int $maxFileSize,
        public ?int $maxTotalSize,
        public ?int $keepSize
    ) {}

    public function getKeepSize(): int
    {
        return $this->keepSize ?? $this->maxFileSize ?? 0;
    }

    /**
     * @param array{
     *     name: string,
     *     mode: string,
     *     dirs: string[],
     *     files: string[],
     *     patterns: string[],
     *     ignore: string[],
     *     max_file_size: int|null,
     *     max_total_size: int|null,
     *     keep_size: int|null
     * } $data
     */
    public static function fromArray(array $data): self
    {
        $mode = AutoClearModeEnum::from($data['mode']);

        return new self(
            name: $data['name'],
            mode: $mode,
            dirs: $data['dirs'],
            files: $data['files'],
            patterns: $data['patterns'],
            ignore: $data['ignore'],
            maxFileSize: $data['max_file_size'],
            maxTotalSize: $data['max_total_size'],
            keepSize: $data['keep_size']
        );
    }
}
