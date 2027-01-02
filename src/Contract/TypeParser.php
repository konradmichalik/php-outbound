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

use DateTimeInterface;
use KonradMichalik\Outbound\Metadata\{ReturnTypeReader, TypeResolver};
use KonradMichalik\Outbound\Value\{Date, Decimal, Iri};
use ReflectionClass;
use ReflectionMethod;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function class_exists;
use function count;
use function enum_exists;
use function implode;
use function in_array;
use function is_subclass_of;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * TypeParser.
 *
 * Reads the type signatures the metadata already holds (`list<Pet>`, `?int`,
 * `array<string, int>`) with class names fully qualified. It covers what the
 * generator emits and what DTOs of this package use; everything else is `mixed`.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeParser
{
    private const array INTEGERS = ['int', 'integer', 'positive-int', 'negative-int', 'non-negative-int', 'non-positive-int'];
    private const array NUMBERS = ['float', 'double'];
    private const array STRINGS = ['string', 'non-empty-string', 'numeric-string', 'lowercase-string', 'class-string'];
    private const array BOOLEANS = ['bool', 'boolean', 'true', 'false'];

    /**
     * @param array<class-string, array{class-string, string}> $discriminators the resolvers of `#[Discriminator]`, by the interface they resolve
     */
    public function parse(string $signature, array $discriminators = []): ContractType
    {
        $signature = trim($signature);
        $nullable = str_starts_with($signature, '?');
        $signature = ltrim($signature, '?');

        $parts = $this->split($signature, '|');
        $withoutNull = array_values(array_filter($parts, static fn (string $part): bool => 'null' !== trim($part)));
        $nullable = $nullable || count($withoutNull) < count($parts);
        if (1 !== count($withoutNull)) {
            return $this->union($withoutNull, $nullable, $discriminators);
        }

        return $this->atom(trim($withoutNull[0]), $discriminators)->withNullable($nullable);
    }

    /**
     * @param list<string>                                     $parts
     * @param array<class-string, array{class-string, string}> $discriminators
     */
    private function union(array $parts, bool $nullable, array $discriminators): ContractType
    {
        return ContractType::union(array_map(fn (string $part): ContractType => $this->parse($part, $discriminators), $parts), $nullable);
    }

    /**
     * @param array<class-string, array{class-string, string}> $discriminators
     */
    private function atom(string $atom, array $discriminators): ContractType
    {
        if (1 === preg_match('/^(?:non-empty-)?(?:list|array|iterable)<(.+)>$/s', $atom, $match)) {
            return $this->collection($this->split($match[1], ','), $discriminators);
        }

        return match (true) {
            in_array($atom, ['list', 'non-empty-list'], true) => new ContractType(TypeKind::List, items: new ContractType(TypeKind::Mixed)),
            in_array($atom, ['array', 'non-empty-array', 'iterable'], true) || str_starts_with($atom, 'array{') => new ContractType(TypeKind::Array),
            in_array($atom, self::INTEGERS, true) || str_starts_with($atom, 'int<') => new ContractType(TypeKind::Integer),
            in_array($atom, self::NUMBERS, true) => new ContractType(TypeKind::Number),
            in_array($atom, self::STRINGS, true) => new ContractType(TypeKind::String),
            in_array($atom, self::BOOLEANS, true) => new ContractType(TypeKind::Boolean),
            default => $this->named($atom, $discriminators),
        };
    }

    /**
     * @param list<string>                                     $arguments
     * @param array<class-string, array{class-string, string}> $discriminators
     */
    private function collection(array $arguments, array $discriminators): ContractType
    {
        $value = $this->parse($arguments[count($arguments) - 1], $discriminators);
        $isMap = 2 === count($arguments) && TypeKind::Integer !== $this->parse($arguments[0])->kind;

        return new ContractType($isMap ? TypeKind::Map : TypeKind::List, items: $value);
    }

    /**
     * @param array<class-string, array{class-string, string}> $discriminators
     */
    private function named(string $name, array $discriminators): ContractType
    {
        $name = ltrim($name, '\\');
        if (isset($discriminators[$name])) {
            return $this->resolved($discriminators[$name]);
        }

        return match (true) {
            Date::class === $name => new ContractType(TypeKind::Date),
            is_subclass_of($name, DateTimeInterface::class) || DateTimeInterface::class === $name => new ContractType(TypeKind::DateTime),
            enum_exists($name) => new ContractType(TypeKind::Enum, class: $name),
            Iri::class === $name || Decimal::class === $name => new ContractType(TypeKind::String),
            class_exists($name) && !(new ReflectionClass($name))->isInternal() => new ContractType(TypeKind::Object, class: $name),
            default => new ContractType(TypeKind::Mixed),
        };
    }

    /**
     * The classes the resolver of an `#[Discriminator]` names in its `@return class-string<A>|class-string<B>`, as one type.
     *
     * @param array{class-string, string} $resolver
     */
    private function resolved(array $resolver): ContractType
    {
        $method = new ReflectionMethod($resolver[0], $resolver[1]);
        $doc = ReturnTypeReader::docType((string) $method->getDocComment(), 'return');
        preg_match_all('/class-string<\\\\?([\\w\\\\]+)>/', null === $doc ? '' : (new TypeResolver())->resolve($doc, $method->getDeclaringClass()), $matches);
        $classes = array_unique($matches[1]);

        return [] === $classes ? new ContractType(TypeKind::Mixed) : $this->parse(implode('|', $classes));
    }

    /**
     * Splits at a separator outside of brackets, so `array<string, int>|null` has two parts.
     *
     * @return list<string>
     */
    private function split(string $signature, string $separator): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        for ($i = 0, $length = strlen($signature); $i < $length; ++$i) {
            $char = $signature[$i];
            if (str_contains('<{(', $char)) {
                ++$depth;
            } elseif (str_contains('>})', $char)) {
                --$depth;
            } elseif ($separator === $char && 0 === $depth) {
                $parts[] = substr($signature, $start, $i - $start);
                $start = $i + 1;
            }
        }
        $parts[] = substr($signature, $start);

        return $parts;
    }
}
