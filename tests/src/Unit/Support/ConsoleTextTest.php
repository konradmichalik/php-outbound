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

namespace KonradMichalik\Outbound\Tests\Unit\Support;

use KonradMichalik\Outbound\Support\ConsoleText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ConsoleTextTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ConsoleTextTest extends TestCase
{
    #[Test]
    public function controlAndBidiCharactersBecomeEscapes(): void
    {
        self::assertSame('a\x09b\x0Ac\x7F\u{0085}d\u{2066}e', ConsoleText::printable("a\tb\nc\x7F\u{85}d\u{2066}e"));
    }

    #[Test]
    public function multilineKeepsNewlinesAndTabs(): void
    {
        self::assertSame("a\tb\nc\\x0Dd", ConsoleText::printable("a\tb\nc\rd", true));
    }

    #[Test]
    public function invalidUtf8IsReplacedInsteadOfDroppingTheText(): void
    {
        self::assertSame('a?b\x1B', ConsoleText::printable("a\xFFb\e"));
    }

    #[Test]
    public function printableTextStaysAsItIs(): void
    {
        self::assertSame('Jürgen <b>x</b> 100%', ConsoleText::printable('Jürgen <b>x</b> 100%'));
    }
}
