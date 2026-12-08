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

namespace KonradMichalik\Outbound\Tests\Unit;

use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\FakeClock;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\{ExtendsWithEndpointsApi, ItemsApi, LazyChildApi, LazyGuardedApi, LazyParentApi, LazyPlainApi, OrphanApi, SharedNameOneApi, SharedNameTwoApi, WithEndpointsApi};
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\TestCase;
use stdClass;

require_once __DIR__.'/Fixtures/Definitions.php';
require_once __DIR__.'/Fixtures/LazyDefinitions.php';

/**
 * OutboundRegistrationTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[CoversClass(Outbound::class)]
#[CoversClass(Registry::class)]
final class OutboundRegistrationTest extends TestCase
{
    #[Test]
    public function apiRegistersTheInterfaceOnFirstUse(): void
    {
        $outbound = Outbound::create();

        self::assertSame([], $outbound->registry()->interfaces());

        $outbound->api(ItemsApi::class);

        self::assertSame([ItemsApi::class], $outbound->registry()->interfaces());
        self::assertSame('my_crm', $outbound->registry()->connectionOf(ItemsApi::class)->name);
    }

    #[Test]
    public function registeringTheSameInterfaceTwiceKeepsOneProxy(): void
    {
        $outbound = Outbound::create();

        self::assertSame($outbound->api(ItemsApi::class), $outbound->api(ItemsApi::class));
        self::assertSame([ItemsApi::class], $outbound->registry()->interfaces());
    }

    #[Test]
    public function registerChecksEveryDeclarationUpFront(): void
    {
        $outbound = Outbound::create()->register(ItemsApi::class, WithEndpointsApi::class);

        self::assertEqualsCanonicalizing([ItemsApi::class, WithEndpointsApi::class], $outbound->registry()->interfaces());
    }

    /**
     * @param class-string $interface
     */
    #[Test]
    #[DataProvider('invalidInterfaces')]
    public function apiRejectsAnInvalidInterfaceImmediately(string $interface, int $code): void
    {
        $outbound = Outbound::create();

        try {
            $outbound->api($interface);
            self::fail('Expected InvalidDefinition.');
        } catch (InvalidDefinition $exception) {
            self::assertSame($code, $exception->getCode());
        }

        self::assertSame([], $outbound->registry()->interfaces());
    }

    /**
     * @return iterable<string, array{class-string, int}>
     */
    public static function invalidInterfaces(): iterable
    {
        yield 'resource without connection' => [OrphanApi::class, 1794700004];
        yield 'not an interface' => [stdClass::class, 1794700001];
    }

    #[Test]
    public function aConnectionNameCollisionAcrossTwoApiCallsIsDetected(): void
    {
        $outbound = Outbound::create();
        $outbound->api(SharedNameOneApi::class);

        try {
            $outbound->api(SharedNameTwoApi::class);
            self::fail('Expected InvalidDefinition.');
        } catch (InvalidDefinition $exception) {
            self::assertSame(1794700024, $exception->getCode());
        }

        self::assertSame([SharedNameOneApi::class], $outbound->registry()->interfaces());
    }

    /**
     * @param list<class-string> $order
     */
    #[Test]
    #[DataProvider('registrationOrders')]
    public function aBaseWithEndpointsAndResourcesIsDetectedInBothOrders(array $order): void
    {
        $outbound = Outbound::create();

        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700025);

        foreach ($order as $interface) {
            $outbound->api($interface);
        }
    }

    /**
     * @return iterable<string, array{list<class-string>}>
     */
    public static function registrationOrders(): iterable
    {
        yield 'base first' => [[WithEndpointsApi::class, ExtendsWithEndpointsApi::class]];
        yield 'resource first' => [[ExtendsWithEndpointsApi::class, WithEndpointsApi::class]];
    }

    #[Test]
    public function etagTrackingFollowsALaterInterfaceWithAnIfMatchEndpoint(): void
    {
        $outbound = Outbound::create();
        $outbound->api(LazyPlainApi::class);

        self::assertFalse($outbound->registry()->connectionOf(LazyPlainApi::class)->tracksEtags);

        $outbound->api(LazyGuardedApi::class);

        self::assertTrue($outbound->registry()->connectionOf(LazyPlainApi::class)->tracksEtags);
        self::assertTrue($outbound->registry()->connectionOf(LazyGuardedApi::class)->tracksEtags);
    }

    #[Test]
    public function cloneSharesTheLazilyGrowingRegistry(): void
    {
        $outbound = Outbound::create();
        $clone = $outbound->withClock(new FakeClock());

        $clone->api(ItemsApi::class);

        self::assertSame([ItemsApi::class], $outbound->registry()->interfaces());
    }

    #[Test]
    public function aNameWithALeadingBackslashOrOtherCaseRegistersTheCanonicalInterface(): void
    {
        $outbound = Outbound::create();

        $outbound->api('\\'.ItemsApi::class);
        $outbound->api(strtolower(ItemsApi::class));

        self::assertSame([ItemsApi::class], $outbound->registry()->interfaces());
    }

    #[Test]
    public function aResourceThatInheritsEndpointsAlsoRegistersItsResourceAncestor(): void
    {
        $mock = new MockTransport();
        $mock->on(LazyParentApi::class, 'find')->respondWithJson('found');
        $outbound = Outbound::create()
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'));

        self::assertSame('found', $outbound->api(LazyChildApi::class)->find(1));
        self::assertEqualsCanonicalizing([LazyChildApi::class, LazyParentApi::class], $outbound->registry()->interfaces());
    }
}
