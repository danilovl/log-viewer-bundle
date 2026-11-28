<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Tests\Unit\Util;

use Danilovl\LogViewerBundle\Util\IntervalParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Generator;

final class IntervalParserTest extends TestCase
{
    #[DataProvider('provideParseCases')]
    public function testParse(string $interval, int $expected): void
    {
        $this->assertSame($expected, IntervalParser::parse($interval));
    }

    /**
     * @return Generator<int, array{0: string, 1: int}>
     */
    public static function provideParseCases(): Generator
    {
        yield ['10 ms', 1];
        yield ['500 ms', 1];
        yield ['1000 ms', 1];
        yield ['1500 ms', 1];
        yield ['2000 ms', 2];
        yield ['5s', 5];
        yield ['5 s', 5];
        yield ['1m', 60];
        yield ['1 m', 60];
        yield ['1h', 3_600];
        yield ['1 h', 3_600];
        yield ['1d', 86_400];
        yield ['1 d', 86_400];
        yield ['5 seconds', 5];
        yield ['1 minute', 60];
        yield ['invalid', 5];
        yield ['-1 minute', 5];
    }
}
