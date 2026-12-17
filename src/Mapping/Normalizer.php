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

namespace KonradMichalik\Outbound\Mapping;

use BackedEnum;
use DateTimeInterface;
use JsonSerializable;
use KonradMichalik\Outbound\Attribute\Sensitive;
use KonradMichalik\Outbound\Support\Redactor;
use KonradMichalik\Outbound\Value\{Decimal, Iri};
use ReflectionObject;
use stdClass;
use Stringable;
use UnitEnum;

use function get_object_vars;
use function is_array;
use function is_bool;
use function is_object;
use function is_scalar;

/**
 * Normalizer.
 *
 * Turns request DTOs into plain arrays. Enums become their backing value, dates
 * use the connection's format, `Decimal` and `Iri` their string value. For query
 * strings, booleans become "true"/"false" (or "1"/"0") and null members vanish.
 * With `$redact`, the members of an object that carry `#[Sensitive]` are replaced by the mask, for output that is shown to people.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Normalizer
{
    public function __construct(
        private string $dateFormat = DateTimeInterface::ATOM,
        private bool $booleansAsDigits = false,
        private bool $redact = false,
    ) {}

    /**
     * Normalization for JSON bodies: scalars keep their type, nulls are kept unless `$omitNull` drops them from objects (lists keep theirs).
     */
    public function forBody(mixed $value, bool $omitNull = false): mixed
    {
        return $this->normalize($value, false, $omitNull);
    }

    /**
     * Normalization for query strings: every leaf is a string, nulls are removed.
     */
    public function forQuery(mixed $value): mixed
    {
        return $this->normalize($value, true, false);
    }

    private function normalize(mixed $value, bool $query, bool $omitNull): mixed
    {
        return match (true) {
            null === $value => null,
            is_bool($value) => $query ? $this->bool($value) : $value,
            $value instanceof BackedEnum => $query ? (string) $value->value : $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format($this->dateFormat),
            $value instanceof Decimal, $value instanceof Iri => $value->value,
            $value instanceof JsonSerializable => $this->normalize($value->jsonSerialize(), $query, $omitNull),
            $value instanceof Stringable => (string) $value,
            is_object($value) => $this->members($this->objectMembers($value), $query, $omitNull),
            is_array($value) => $this->members($value, $query, $omitNull),
            default => $query && is_scalar($value) ? (string) $value : $value,
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function objectMembers(object $value): array
    {
        $members = get_object_vars($value);
        if (!$this->redact) {
            return $members;
        }
        foreach ((new ReflectionObject($value))->getProperties() as $property) {
            $name = $property->getName();
            if (null !== ($members[$name] ?? null) && [] !== $property->getAttributes(Sensitive::class)) {
                $members[$name] = Redactor::MASK;
            }
        }

        return $members;
    }

    /**
     * @param array<array-key, mixed> $members
     *
     * @return array<array-key, mixed>|stdClass
     */
    private function members(array $members, bool $query, bool $omitNull): array|stdClass
    {
        $normalized = $this->filtered($members, $query, $omitNull);

        return $omitNull && [] === $normalized && [] !== $members && !array_is_list($members) ? new stdClass() : $normalized;
    }

    /**
     * @param array<array-key, mixed> $members
     *
     * @return array<array-key, mixed>
     */
    private function filtered(array $members, bool $query, bool $omitNull): array
    {
        $normalized = [];
        $isList = array_is_list($members);
        foreach ($members as $key => $member) {
            $value = $this->normalize($member, $query, $omitNull);
            if ($query && (null === $value || [] === $value)) {
                continue;
            }
            if ($omitNull && null === $value && !$isList) {
                continue;
            }
            $normalized[$key] = $value;
        }

        return $query && $isList ? array_values($normalized) : $normalized;
    }

    private function bool(bool $value): string
    {
        if ($this->booleansAsDigits) {
            return $value ? '1' : '0';
        }

        return $value ? 'true' : 'false';
    }
}
