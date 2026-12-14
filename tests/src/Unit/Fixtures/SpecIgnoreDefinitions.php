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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\SpecIgnore;

use KonradMichalik\Outbound\Attribute\{Connection, Get, Resource, SpecIgnore};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[SpecIgnore('whole enum')]
enum LevelEnum: string
{
    case Low = 'low';
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ThingDto
{
    public function __construct(
        #[SpecIgnore('legacy field', only: ['property-type'])]
        public ?int $count = null,
        public ?LevelEnum $level = null,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(name: 'ignores', baseUri: 'https://api.example.com/v1')]
#[SpecIgnore('the spec has more', only: ['new-operation'])]
interface IgnoresApi {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/things')]
interface ThingApi extends IgnoresApi
{
    #[Get]
    #[SpecIgnore('removed upstream soon', only: ['missing-operation'])]
    public function all(): ThingDto;
}
