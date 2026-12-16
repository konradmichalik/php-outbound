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

namespace KonradMichalik\Outbound\Contract;

/**
 * TypeKind.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
enum TypeKind: string
{
    case Integer = 'integer';
    case Number = 'number';
    case String = 'string';
    case Boolean = 'boolean';
    case DateTime = 'date-time';

    /** A day without time, `format: date` or `Value\Date`; it is sent differently from a timestamp. */
    case Date = 'date';

    /** A list; the element type is `items`. */
    case List = 'list';

    /** A string-keyed map; the value type is `items`. */
    case Map = 'map';

    /** An array without a declared element type. */
    case Array = 'array';

    /** A DTO class, described by a ContractObject. */
    case Object = 'object';

    /** An enum, described by a ContractEnum. */
    case Enum = 'enum';

    /** One of several types; they are the `members`. */
    case Union = 'union';

    /** Anything the contract does not model. */
    case Mixed = 'mixed';
}
