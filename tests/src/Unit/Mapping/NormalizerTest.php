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

use DateTimeImmutable;
use JsonSerializable;
use KonradMichalik\Outbound\Mapping\Normalizer;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\Normalizer\{Account, Credentials, Direction, Filter, Label, Priority, Reference};
use KonradMichalik\Outbound\Value\{Decimal, Iri};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../Fixtures/NormalizerDefinitions.php';

/**
 * NormalizerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class NormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, mixed, mixed}>
     */
    public static function leaves(): iterable
    {
        $date = new DateTimeImmutable('2026-03-04T05:06:07+00:00');

        yield 'int' => [5, 5, '5'];
        yield 'float' => [1.5, 1.5, '1.5'];
        yield 'string' => ['text', 'text', 'text'];
        yield 'true' => [true, true, 'true'];
        yield 'false' => [false, false, 'false'];
        yield 'backed enum' => [Priority::High, 3, '3'];
        yield 'unit enum' => [Direction::Inbound, 'Inbound', 'Inbound'];
        yield 'date in the default format' => [$date, '2026-03-04T05:06:07+00:00', '2026-03-04T05:06:07+00:00'];
        yield 'decimal' => [new Decimal('12.50'), '12.50', '12.50'];
        yield 'iri' => [new Iri('/api/locations/42'), '/api/locations/42', '/api/locations/42'];
        yield 'stringable' => [new Label(), 'label-text', 'label-text'];
        yield 'json serializable' => [new Reference(), ['id' => 7, 'archived' => false], ['id' => '7', 'archived' => 'false']];
    }

    #[Test]
    #[DataProvider('leaves')]
    public function bodiesKeepTypesAndQueriesBecomeStrings(mixed $value, mixed $body, mixed $query): void
    {
        $normalizer = new Normalizer();

        self::assertSame($body, $normalizer->forBody($value));
        self::assertSame($query, $normalizer->forQuery($value));
    }

    #[Test]
    public function nullIsKeptInBodiesAndDroppedFromQueries(): void
    {
        $normalizer = new Normalizer();
        $filter = new Filter('pets', null, true);

        self::assertSame(['name' => 'pets', 'note' => null, 'active' => true, 'tags' => []], $normalizer->forBody($filter));
        self::assertSame(['name' => 'pets', 'active' => 'true'], $normalizer->forQuery($filter));
        self::assertNull($normalizer->forBody(null));
        self::assertNull($normalizer->forQuery(null));
    }

    #[Test]
    public function omittingNullDropsItFromObjectsAtEveryLevel(): void
    {
        $normalizer = new Normalizer();

        self::assertSame(['name' => 'pets', 'active' => true, 'tags' => []], $normalizer->forBody(new Filter('pets', null, true), omitNull: true));
        self::assertSame(['b' => ['d' => 1]], $normalizer->forBody(['a' => null, 'b' => ['c' => null, 'd' => 1]], omitNull: true));
    }

    #[Test]
    public function omittingNullKeepsNullInListsAndAtTheRoot(): void
    {
        $normalizer = new Normalizer();

        self::assertSame([1, null, 2], $normalizer->forBody([1, null, 2], omitNull: true));
        self::assertSame(['l' => [null, ['x' => 1]]], $normalizer->forBody(['l' => [null, ['x' => 1, 'y' => null]]], omitNull: true));
        self::assertNull($normalizer->forBody(null, omitNull: true));
    }

    #[Test]
    public function omittingNullReachesIntoJsonSerializableValues(): void
    {
        $serializable = new class implements JsonSerializable {
            /**
             * @return array<string, int|null>
             */
            public function jsonSerialize(): array
            {
                return ['a' => null, 'b' => 1];
            }
        };

        self::assertSame(['inner' => ['b' => 1]], (new Normalizer())->forBody(['inner' => $serializable, 'gone' => null], omitNull: true));
    }

    #[Test]
    public function valueObjectsBecomeTheirWireValueInBodies(): void
    {
        self::assertSame(['d' => '1.50', 'i' => 'https://example.com/a'], (new Normalizer())->forBody(['d' => new Decimal('1.50'), 'i' => new Iri('https://example.com/a')]));
    }

    #[Test]
    public function anObjectWhoseMembersAreAllNullStaysAnObject(): void
    {
        $normalizer = new Normalizer();

        self::assertSame('{"nested":{},"list":[]}', json_encode($normalizer->forBody(['nested' => ['a' => null], 'list' => []], omitNull: true)));
        self::assertSame('{}', json_encode($normalizer->forBody((object) ['a' => null], omitNull: true)));
    }

    #[Test]
    public function omittingNullKeepsEmptyValuesAndFalse(): void
    {
        $normalizer = new Normalizer();

        self::assertSame(['a' => [], 'b' => '', 'c' => false, 'd' => 0], $normalizer->forBody(['a' => [], 'b' => '', 'c' => false, 'd' => 0, 'e' => null], omitNull: true));
    }

    #[Test]
    public function aListStaysAListWhenNullsAreDroppedFromQueries(): void
    {
        $normalizer = new Normalizer();

        self::assertSame(['1', '2'], $normalizer->forQuery([1, null, 2]));
        self::assertSame([1, null, 2], $normalizer->forBody([1, null, 2]));
        self::assertSame(['a' => '1', 'c' => '2'], $normalizer->forQuery(['a' => 1, 'b' => null, 'c' => 2]));
    }

    #[Test]
    public function emptyListsAreDroppedFromQueriesOnly(): void
    {
        $normalizer = new Normalizer();

        self::assertSame(['a' => 1, 'empty' => []], $normalizer->forBody(['a' => 1, 'empty' => []]));
        self::assertSame(['a' => '1'], $normalizer->forQuery(['a' => 1, 'empty' => []]));
    }

    #[Test]
    public function nestedMembersAreNormalizedRecursively(): void
    {
        $normalizer = new Normalizer();
        $filter = new Filter('pets', 'x', false, [Priority::High, true, 2]);

        self::assertSame(
            ['name' => 'pets', 'note' => 'x', 'active' => false, 'tags' => [3, true, 2]],
            $normalizer->forBody($filter),
        );
        self::assertSame(
            ['name' => 'pets', 'note' => 'x', 'active' => 'false', 'tags' => ['3', 'true', '2']],
            $normalizer->forQuery($filter),
        );
    }

    #[Test]
    public function datesUseTheConfiguredFormat(): void
    {
        $normalizer = new Normalizer(dateFormat: 'Y-m-d');

        self::assertSame('2026-03-04', $normalizer->forBody(new DateTimeImmutable('2026-03-04T05:06:07+00:00')));
    }

    #[Test]
    public function queryBooleansCanBeNumeric(): void
    {
        $normalizer = new Normalizer(booleansAsDigits: true);

        self::assertSame(['on' => '1', 'off' => '0'], $normalizer->forQuery(['on' => true, 'off' => false]));
        self::assertSame(['on' => true, 'off' => false], $normalizer->forBody(['on' => true, 'off' => false]));
    }

    #[Test]
    public function sensitivePropertiesAreMaskedAtEveryDepthWhenRedacting(): void
    {
        $account = new Account('ann', 'hunter2', new Credentials('t0ken', true), ['a', 'b']);

        self::assertSame(
            ['user' => 'ann', 'password' => '[redacted]', 'credentials' => ['token' => '[redacted]', 'active' => true], 'recoveryCodes' => '[redacted]'],
            (new Normalizer(redact: true))->forBody($account),
        );
        self::assertSame(
            ['user' => 'ann', 'password' => '[redacted]', 'credentials' => ['token' => '[redacted]', 'active' => 'true'], 'recoveryCodes' => '[redacted]'],
            (new Normalizer(redact: true))->forQuery($account),
        );
        self::assertSame(
            [['user' => 'ann', 'password' => '[redacted]', 'credentials' => ['token' => '[redacted]', 'active' => true], 'recoveryCodes' => '[redacted]']],
            (new Normalizer(redact: true))->forBody([$account]),
        );
    }

    #[Test]
    public function sensitivePropertiesAreSentAsTheyAreWithoutRedaction(): void
    {
        $account = new Account('ann', 'hunter2', new Credentials('t0ken', true), ['a']);

        self::assertSame(
            ['user' => 'ann', 'password' => 'hunter2', 'credentials' => ['token' => 't0ken', 'active' => true], 'recoveryCodes' => ['a']],
            (new Normalizer())->forBody($account),
        );
    }

    #[Test]
    public function aNullSensitivePropertyStaysNullAndIsStillDroppedWhenNullsAreOmitted(): void
    {
        $account = new Account('ann', null, new Credentials('t0ken', true));
        $normalizer = new Normalizer(redact: true);

        self::assertSame(['user' => 'ann', 'password' => null, 'credentials' => ['token' => '[redacted]', 'active' => true], 'recoveryCodes' => '[redacted]'], $normalizer->forBody($account));
        self::assertSame(['user' => 'ann', 'credentials' => ['token' => '[redacted]', 'active' => true], 'recoveryCodes' => '[redacted]'], $normalizer->forBody($account, omitNull: true));
    }
}
