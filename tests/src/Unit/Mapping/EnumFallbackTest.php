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

namespace KonradMichalik\Outbound\Tests\Unit\Mapping;

use KonradMichalik\Outbound\Attribute\{Connection, MapKeys};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Exception\{ApiMappingFailed, InvalidDefinition};
use KonradMichalik\Outbound\Mapping\{EnumFallbacks, ValinorMapper};
use KonradMichalik\Outbound\Metadata\{ConnectionMetadata, FallbackValidator, Registry};
use KonradMichalik\Outbound\Outbound;
use KonradMichalik\Outbound\Proxy\FileProxyStore;
use KonradMichalik\Outbound\Testing\MockTransport;
use KonradMichalik\Outbound\Tests\Support\{FakeClock, RecordingLogger};
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Fallback\{Broken, BrokenApi, Order, OrdersApi, Priority, Status, Strict, TwinWithoutFallback, Twins, UnitFallback};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function enum_exists;
use function str_repeat;

require_once __DIR__.'/../Fixtures/FallbackDefinitions.php';

/**
 * EnumFallbackTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class EnumFallbackTest extends TestCase
{
    private RecordingLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new RecordingLogger();
    }

    #[Test]
    public function anUnknownValueMapsToTheFallbackCaseAndIsLogged(): void
    {
        $order = $this->map(Order::class, ['status' => 'refunded', 'priority' => 1]);

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Status::Unknown, $order->status);
        self::assertCount(1, $this->logger->records);
        self::assertSame('warning', $this->logger->records[0]['level']);
        self::assertSame('{endpoint} received the unknown value {value} for {enum}, mapped to {case}.', $this->logger->records[0]['message']);
        self::assertSame(['endpoint' => 'OrdersApi::order', 'value' => 'refunded', 'enum' => Status::class, 'case' => 'Unknown'], $this->logger->records[0]['context']);
    }

    #[Test]
    public function knownValuesAreMappedWithoutALogLine(): void
    {
        $order = $this->map(Order::class, ['status' => 'paid', 'priority' => 2]);

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Status::Paid, $order->status);
        self::assertSame([], $this->logger->records);
    }

    #[Test]
    public function everyUnknownValueOfAResponseIsMappedAndLogged(): void
    {
        $order = $this->map(Order::class, ['status' => 'x', 'priority' => 7, 'history' => ['open', 'y', 'paid'], 'previous' => 'z']);

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Status::Unknown, $order->status);
        self::assertSame(Priority::Other, $order->priority);
        self::assertSame([Status::Open, Status::Unknown, Status::Paid], $order->history);
        self::assertSame(Status::Unknown, $order->previous);
        self::assertSame(['x', '7', 'y', 'z'], array_map(static fn (array $record): mixed => $record['context']['value'], $this->logger->records));
    }

    #[Test]
    public function aListOfObjectsIsReplacedAtTheIndexOfTheOffendingItem(): void
    {
        $orders = $this->map('list<'.Order::class.'>', [['status' => 'open', 'priority' => 1], ['status' => 'gone', 'priority' => 1, 'history' => ['nope']]]);

        self::assertIsArray($orders);
        [$first, $second] = $orders;
        self::assertInstanceOf(Order::class, $first);
        self::assertInstanceOf(Order::class, $second);
        self::assertSame(Status::Open, $first->status);
        self::assertSame(Status::Unknown, $second->status);
        self::assertSame([Status::Unknown], $second->history);
    }

    #[Test]
    public function aKeyConvertedToCamelCaseIsReplacedAtItsConvertedPath(): void
    {
        $order = $this->map(Order::class, ['status' => 'open', 'priority' => 1, 'next_status' => 'later'], new Connection('https://x', responseKeyCase: KeyCase::Camel));

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Status::Unknown, $order->nextStatus);
    }

    #[Test]
    public function aKeyRenamedByMapKeysIsReplacedAtItsNewPath(): void
    {
        $order = $this->map(Order::class, ['state' => 'nope', 'priority' => 1], mapKeys: new MapKeys(['state' => 'status']));

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Status::Unknown, $order->status);
    }

    #[Test]
    public function aBareEnumAsTheReturnTypeFallsBack(): void
    {
        self::assertSame(Status::Unknown, $this->map(Status::class, 'whatever'));
        self::assertSame(Priority::Other, $this->map(Priority::class, 99));
    }

    #[Test]
    public function aLongValueIsCutAndControlCharactersAreRemovedFromTheLog(): void
    {
        $this->map(Order::class, ['status' => str_repeat('a', 100)."\nforged line", 'priority' => 1]);
        $this->map(Order::class, ['status' => "two\nlines", 'priority' => 1]);

        self::assertSame(str_repeat('a', 64).'...', $this->logger->records[0]['context']['value']);
        self::assertSame('two lines', $this->logger->records[1]['context']['value']);
    }

    #[Test]
    public function aValueOfTheWrongTypeStaysAnError(): void
    {
        $this->expectException(ApiMappingFailed::class);
        $this->expectExceptionCode(1794700110);

        $this->map(Order::class, ['status' => 'open', 'priority' => 'high']);
    }

    #[Test]
    public function aNullForARequiredEnumStaysAnError(): void
    {
        $this->expectException(ApiMappingFailed::class);

        $this->map(Order::class, ['status' => null, 'priority' => 1]);
    }

    #[Test]
    public function anEnumWithoutTheAttributeStaysStrict(): void
    {
        $this->expectException(ApiMappingFailed::class);
        $this->expectExceptionCode(1794700110);

        $this->map(Order::class, ['status' => 'open', 'priority' => 1, 'kind' => 'c']);
    }

    #[Test]
    public function aStrictEnumDoesNotBorrowTheFallbackOfAnotherOne(): void
    {
        try {
            $this->map(Order::class, ['status' => 'zzz', 'priority' => 1, 'kind' => 'c']);
            self::fail('The strict enum has to fail.');
        } catch (ApiMappingFailed $exception) {
            self::assertStringContainsString('kind', $exception->getMessage());
            self::assertStringNotContainsString('status', $exception->getMessage());
        }
        self::assertCount(1, $this->logger->records, 'only the status of the failed call is reported');
        $order = $this->map(Order::class, ['status' => 'open', 'priority' => 1, 'kind' => 'a']);
        self::assertInstanceOf(Order::class, $order);
        self::assertSame(Strict::A, $order->kind);
    }

    #[Test]
    public function enumsSharingTheirValuesWithAStrictEnumStayStrictBecauseTheFailedNodeCannotBeTold(): void
    {
        self::assertTrue(enum_exists(TwinWithoutFallback::class));

        try {
            $this->map(Twins::class, ['one' => 'twin-z']);
            self::fail('The two enums cannot be told apart.');
        } catch (ApiMappingFailed) {
        }

        self::assertSame([], $this->logger->records);
    }

    #[Test]
    public function theErrorTextNamesNeitherTheValueNorTheLog(): void
    {
        try {
            $this->map(Order::class, ['status' => 'open', 'priority' => 1, 'kind' => 'secret-value']);
            self::fail('The strict enum has to fail.');
        } catch (ApiMappingFailed $exception) {
            self::assertStringNotContainsString('secret-value', $exception->getMessage());
        }
        self::assertSame([], $this->logger->records);
    }

    #[Test]
    public function twoFallbackCasesAreRejectedWhenTheMapperNeedsThem(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700260);

        $this->map(Broken::class, ['flag' => 'nothing']);
    }

    #[Test]
    public function aFallbackOnAUnitEnumIsRejected(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700261);

        EnumFallbacks::caseOf(UnitFallback::class);
    }

    #[Test]
    public function theCompiledRegistryRejectsAnEnumWithTwoFallbackCases(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionCode(1794700260);

        (new FallbackValidator())->validate(Registry::build([BrokenApi::class]));
    }

    #[Test]
    public function theCompiledRegistryAcceptsEnumsWithOneOrNoFallbackCase(): void
    {
        (new FallbackValidator())->validate(Registry::build([OrdersApi::class]));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function aCallThroughOutboundLogsOnTheLoggerOfTheClient(): void
    {
        $mock = new MockTransport();
        $mock->on(OrdersApi::class, 'order')->respondWithJson(['status' => 'refunded', 'priority' => 1]);
        $api = Outbound::create()->register(OrdersApi::class)
            ->withTransport($mock)
            ->withClock(new FakeClock())
            ->withLogger($this->logger)
            ->withProxyStore(new FileProxyStore(sys_get_temp_dir().'/outbound-test-proxies'))
            ->api(OrdersApi::class);

        self::assertSame(Status::Unknown, $api->order()->status);
        $warnings = array_values(array_filter($this->logger->records, static fn (array $record): bool => 'warning' === $record['level']));
        self::assertCount(1, $warnings);
        self::assertSame('refunded', $warnings[0]['context']['value']);
        self::assertSame('OrdersApi::order', $warnings[0]['context']['endpoint']);
    }

    private function map(string $signature, mixed $data, ?Connection $connection = null, ?MapKeys $mapKeys = null): mixed
    {
        $metadata = new ConnectionMetadata('fallback', OrdersApi::class, $connection ?? new Connection('https://x'));

        return (new ValinorMapper(null, $this->logger))->map($signature, $data, $metadata, $mapKeys, 'OrdersApi::order');
    }
}
