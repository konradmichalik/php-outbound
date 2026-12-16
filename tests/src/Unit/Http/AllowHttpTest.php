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

namespace KonradMichalik\Outbound\Tests\Unit\Http;

use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\HttpOnlyApi;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/Definitions.php';

/**
 * AllowHttpTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AllowHttpTest extends TestCase
{
    #[Test]
    public function anHttpConnectionSendsPlainHttpAndKeepsThePrivateNetworkBlock(): void
    {
        $mock = new MockTransport();
        $mock->on(HttpOnlyApi::class, 'data')->respondWith(200, 'ok', ['content-type' => 'text/plain']);

        $result = Outbound::create()->register(HttpOnlyApi::class)->withTransport($mock)->api(HttpOnlyApi::class)->data();

        self::assertSame('ok', $result);
        self::assertSame('http://open.example.com/data', $mock->calls()[0]->request->url);
        self::assertFalse($mock->calls()[0]->options->allowPrivateNetwork);
    }
}
