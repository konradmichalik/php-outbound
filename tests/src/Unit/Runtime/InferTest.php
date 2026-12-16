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

use KonradMichalik\Outbound\Exception\{ApiMappingFailed, InvalidDefinition};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Infer\{Ball, BrokenInferApi, Cat, Dog, InferApi, Owner};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sys_get_temp_dir;

require_once __DIR__.'/../Fixtures/InferDefinitions.php';

/**
 * InferTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InferTest extends TestCase
{
    private MockTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new MockTransport();
    }

    #[Test]
    public function aResponseIsMappedToTheClassTheInferCallbackNames(): void
    {
        $this->transport->onKey('InferApi::pet')->respondWithJson(['petType' => 'dog', 'name' => 'Rex', 'barks' => 3]);

        self::assertEquals(new Dog('Rex', 3), $this->api()->pet());
    }

    #[Test]
    public function theDataDecidesWhichClassItIs(): void
    {
        $this->transport->onKey('InferApi::pet')->respondWithJson(['petType' => 'cat', 'name' => 'Tom', 'indoor' => true]);

        self::assertEquals(new Cat('Tom', true), $this->api()->pet());
    }

    #[Test]
    public function severalInterfacesOfOneResponseAreEachInferred(): void
    {
        $this->transport->onKey('InferApi::owner')->respondWithJson(['pet' => ['petType' => 'cat', 'name' => 'Tom', 'indoor' => true], 'toy' => ['toyType' => 'ball', 'size' => 2]]);

        self::assertEquals(new Owner(new Cat('Tom', true), new Ball(2)), $this->api()->owner());
    }

    #[Test]
    public function everyItemOfAListIsInferredOnItsOwn(): void
    {
        $this->transport->onKey('InferApi::pets')->respondWithJson([
            ['petType' => 'cat', 'name' => 'Tom', 'indoor' => false],
            ['petType' => 'dog', 'name' => 'Rex', 'barks' => 1],
        ]);

        self::assertEquals([new Cat('Tom', false), new Dog('Rex', 1)], $this->api()->pets());
    }

    #[Test]
    public function anInterfaceWithoutInferCannotBeMapped(): void
    {
        $this->transport->onKey('InferApi::bare')->respondWithJson(['petType' => 'dog', 'name' => 'Rex', 'barks' => 3]);

        $this->expectException(ApiMappingFailed::class);

        $this->api()->bare();
    }

    #[Test]
    public function aCallbackThatIsNoStaticMethodIsRejected(): void
    {
        try {
            Outbound::create()->register(BrokenInferApi::class)->withTransport($this->transport)->api(BrokenInferApi::class);
            self::fail('An invalid definition was expected.');
        } catch (InvalidDefinition $exception) {
            self::assertSame(1794700257, $exception->getCode());
            self::assertStringStartsWith('BrokenInferApi::pet: ', $exception->getMessage());
        }
    }

    private function api(): InferApi
    {
        return Outbound::create()->register(InferApi::class)
            ->withClock(new FakeClock())
            ->withTransport($this->transport)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(InferApi::class);
    }
}
