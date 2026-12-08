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

namespace KonradMichalik\Outbound\Tests\Unit\Runtime;

use KonradMichalik\Outbound\Context\SapiExecutionContext;
use KonradMichalik\Outbound\Runtime\{RequestBudget, Settings};
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use PHPUnit\Framework\Attributes\{CoversClass, Test};
use PHPUnit\Framework\TestCase;

/**
 * RequestBudgetTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(RequestBudget::class)]
final class RequestBudgetTest extends TestCase
{
    #[Test]
    public function aResetStartsTheBudgetOfTheNextRequestInALongRunningWorker(): void
    {
        $clock = new FakeClock();
        $budget = new RequestBudget(new Settings(webBudget: 8.0), new SapiExecutionContext(web: true), $clock);

        $budget->remaining();
        $clock->advance(10);
        self::assertSame(0.0, $budget->remaining());

        $budget->reset();
        self::assertSame(8.0, $budget->remaining());
    }
}
