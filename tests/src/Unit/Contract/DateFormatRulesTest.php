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

use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, Finding};
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Spec\SpecReader;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\DateFormat\{DatesApi, DaysApi};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;

require_once __DIR__.'/../Fixtures/DateFormatDefinitions.php';

/**
 * DateFormatRulesTest.
 *
 * A day (`format: date`, `Value\Date`) and a timestamp (`format: date-time`, `\DateTimeInterface`) are sent differently.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DateFormatRulesTest extends TestCase
{
    #[Test]
    public function daysAndTimestampsInTheirPlacesProduceNoFindings(): void
    {
        self::assertSame([], $this->check('date', 'date-time'));
    }

    #[Test]
    public function aTimestampForADayAndADayForATimestampAreReported(): void
    {
        self::assertSame([
            'breaking parameter-type: DatesApi::timestamp sends query parameter "at" as date-time, the spec declares date',
            'breaking parameter-type: DatesApi::day sends query parameter "day" as date, the spec declares date-time',
            'breaking body-type: DatesApi::when sends the body as date, the spec declares date-time',
            'breaking property-type: EventDto::$at is date-time, the spec declares date',
        ], $this->check('date-time', 'date'));
    }

    #[Test]
    public function aConnectionThatFormatsDatesAsDaysSendsADay(): void
    {
        self::assertSame([], $this->check('date', 'date', DaysApi::class));
        self::assertSame(['breaking parameter-type: DaysApi::timestamp sends query parameter "at" as date, the spec declares date-time'], $this->check('date', 'date-time', DaysApi::class));
    }

    /**
     * @param string       $day       the format the spec gives the values the client sends as a day
     * @param string       $timestamp the format the spec gives the values the client sends as a timestamp
     * @param class-string $api
     *
     * @return list<string> severity, code and message of the findings that are no info
     */
    private function check(string $day, string $timestamp, string $api = DatesApi::class): array
    {
        $ok = ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string']]]]];
        $query = static fn (string $name, string $format): array => ['get' => ['parameters' => [['name' => $name, 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => $format]]], 'responses' => $ok]];
        $body = static fn (array $schema): array => ['post' => ['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $schema]]], 'responses' => $ok]];
        $spec = (new SpecReader())->read([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Dates', 'version' => '1'],
            'servers' => [['url' => 'https://dates.example.com']],
            'paths' => [
                '/timestamp' => $query('at', $timestamp),
                '/day' => $query('day', $day),
                '/when' => $body(['type' => 'string', 'format' => $day]),
                '/event' => $body(['type' => 'object', 'required' => ['at'], 'properties' => ['at' => ['type' => 'string', 'format' => $timestamp]]]),
                '/either' => ['get' => ['parameters' => [['name' => 'at', 'in' => 'query', 'required' => true, 'schema' => ['oneOf' => [['type' => 'integer'], ['type' => 'string', 'format' => $day]]]]], 'responses' => $ok]],
                '/answer' => ['get' => ['responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['type' => 'string', 'format' => $day]]]]]]],
            ],
        ]);
        $registry = Registry::build([$api]);
        $client = (new ClientReader())->read($registry, $registry->connectionNames()[0]);
        $findings = array_values(array_filter((new ContractComparator())->compare($client, $spec), static fn (Finding $finding): bool => 'info' !== $finding->severity->value && 'missing-operation' !== $finding->code && 'new-operation' !== $finding->code));

        return array_map(static fn (Finding $finding): string => $finding->severity->value.' '.$finding->code.': '.$finding->message, $findings);
    }
}
