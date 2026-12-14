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

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Attribute\SpecIgnore;
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SpecIgnoreTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecIgnoreTest extends TestCase
{
    #[Test]
    public function keepsTheReasonAndTheCodes(): void
    {
        $ignore = new SpecIgnore('known', ['property-type']);

        self::assertSame('known', $ignore->reason);
        self::assertSame(['property-type'], $ignore->only);
        self::assertSame([], (new SpecIgnore('known'))->only);
    }

    #[Test]
    public function aBlankReasonIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700253);

        new SpecIgnore("  \n");
    }

    #[Test]
    public function aBlankCodeIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700254);
        $this->expectExceptionMessage('(reason: known)');

        new SpecIgnore('known', ['property-type', ' ']);
    }
}
