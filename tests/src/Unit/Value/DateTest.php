<?php

declare(strict_types=1);

/*
 * This file is part of the "php-outbound" Composer package.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Outbound\Tests\Unit\Value;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use KonradMichalik\Outbound\Value\Date;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

final class DateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function days(): iterable
    {
        yield 'a day' => ['2026-12-16', '2026-12-16'];
        yield 'a timestamp keeps the day it names' => ['2026-12-16T23:30:00-05:00', '2026-12-16'];
        yield 'a timestamp with a space' => ['2026-12-16 08:15', '2026-12-16'];
    }

    #[Test]
    #[DataProvider('days')]
    public function aDayIsKeptAsYmd(string $value, string $day): void
    {
        $date = new Date($value);

        self::assertSame($day, $date->value);
        self::assertSame($day, (string) $date);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noDays(): iterable
    {
        yield 'a word' => ['someday'];
        yield 'a day that does not exist' => ['2026-02-30'];
        yield 'text after the day' => ['2026-12-16garbage'];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('noDays')]
    public function aValueThatIsNoDayIsRejectedWithoutQuotingIt(string $value): void
    {
        try {
            new Date($value);
            self::fail('No exception');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700259, $exception->getCode());
            self::assertStringNotContainsString('' !== $value ? $value : 'x', $exception->getMessage());
        }
    }

    #[Test]
    public function aDateTimeGivesItsDayInItsOwnTimezone(): void
    {
        self::assertSame('2026-12-16', Date::fromDateTime(new DateTimeImmutable('2026-12-16 23:30', new DateTimeZone('America/New_York')))->value);
    }

    #[Test]
    public function theDayBecomesMidnight(): void
    {
        self::assertEquals(new DateTimeImmutable('2026-12-16 00:00:00'), (new Date('2026-12-16'))->toDateTime());
    }

    #[Test]
    public function theSameDayIsEqual(): void
    {
        self::assertEquals(new Date('2026-12-16'), new Date('2026-12-16T10:30:00+01:00'));
    }
}
