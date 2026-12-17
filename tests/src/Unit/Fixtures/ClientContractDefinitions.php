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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\ClientContract;

use DateInterval;
use KonradMichalik\Outbound\Attribute\{Connection, Get, MapKeys, Query, Resource};
use KonradMichalik\Outbound\Enum\KeyCase;
use KonradMichalik\Outbound\Format\JsonApi;
use KonradMichalik\Outbound\Tests\Unit\Fixtures\ClientContract\Base\{BaseShape, Label};
use KonradMichalik\Outbound\Value\{Decimal, Deferred, Iri, Setting};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'trailing', baseUri: 'https://api.example.com/v1/', responseKeyCase: KeyCase::Camel)]
interface TrailingSlashApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/towns')]
interface TownsApi extends TrailingSlashApi
{
    /**
     * @return list<array<string, string>>
     */
    #[Get]
    #[MapKeys(['towns' => 'cities'])]
    public function all(): array;

    /**
     * @param array<string, int>|null $filter
     * @param mixed                   $untyped
     */
    #[Get('/search')]
    public function search(#[Query] ?array $filter = null, #[Query] $untyped = null): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'dynamic', baseUri: new Setting('client.baseUri'), allowedHosts: ['api.example.com'])]
interface DynamicApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/ping')]
interface PingApi extends DynamicApi
{
    #[Get]
    public function ping(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum Mood
{
    case Happy;
    case Sad;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Circle extends BaseShape {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Promoted
{
    public function __construct(
        /** @var list<Label> */
        public array $labels,
        public ?Mood $mood = null,
        public ?DateInterval $span = null,
        public ?Iri $link = null,
        public ?Decimal $price = null,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/shapes')]
interface ShapesApi extends TrailingSlashApi
{
    #[Get('/circle')]
    public function circle(): Circle;

    #[Get('/promoted')]
    public function promoted(): Promoted;

    /**
     * @param int    $a uses $b here
     * @param string $b the real one
     *
     * @return Deferred<string|null>
     */
    #[Get('/docs')]
    public function docs(#[Query] int|string $a, #[Query] int|string $b): Deferred;

    /**
     * @param array<int<0, max>, string> $byIndex
     */
    #[Get('/indexed')]
    public function indexed(#[Query] array $byIndex): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'envelope', baseUri: 'https://api.example.com')]
interface EnvelopeApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/env')]
interface EnvelopeItemsApi extends EnvelopeApi
{
    #[Get('/plain')]
    public function plain(): string;

    #[Get('/wrapped', unwrap: 'data')]
    public function wrapped(): string;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'jsonapi', baseUri: 'https://api.example.com', format: new JsonApi())]
interface JsonApiConnection {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/items')]
interface JsonApiItemsApi extends JsonApiConnection
{
    #[Get]
    public function item(): string;
}
