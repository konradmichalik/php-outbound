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

namespace KonradMichalik\Outbound\Value;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Stringable;

use function preg_match;

/**
 * Date.
 *
 * A calendar day for the `format: date` of OpenAPI, kept and sent as `Y-m-d`
 * whatever the connection's `dateFormat` is. A timestamp keeps the day it names.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Date implements Stringable
{
    private const string FORMAT = 'Y-m-d';

    public string $value;

    public function __construct(string $value)
    {
        $day = 1 === preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ]\d{2}:\d{2}.*)?$/', $value, $match) ? $match[1] : '';
        $date = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $day);
        // createFromFormat moves a day that does not exist into the next month.
        if (false === $date || $date->format(self::FORMAT) !== $day) {
            throw new InvalidArgumentException('The value is no day in the form Y-m-d.', 1794700259);
        }
        $this->value = $day;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public static function fromDateTime(DateTimeInterface $date): self
    {
        return new self($date->format(self::FORMAT));
    }

    public function toDateTime(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->value);
    }
}
