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

use KonradMichalik\Outbound\Codegen\SchemaType;
use KonradMichalik\Outbound\Metadata\ParameterKind;
use KonradMichalik\Outbound\Spec\Pointer;

use function array_diff_key;
use function array_filter;
use function array_keys;
use function array_map;
use function array_pop;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function json_encode;
use function sprintf;
use function str_contains;
use function strval;

/**
 * ObjectRules.
 *
 * Follows a type that both sides agree on in kind into its DTOs and enums and
 * compares them with the spec schema: properties by name, required-ness and
 * type, enum values. A DTO and schema pair is reported once, so a DTO that
 * refers to itself ends and a DTO used by many operations is not repeated.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ObjectRules
{
    /** @var array<string, true> */
    private array $seen = [];

    /** @var array<string, true> the DTO and schema pairs being followed right now, to stop at a cycle */
    private array $active = [];

    public function __construct(
        private readonly ClientContract $client,
        private readonly SpecNormalizer $normalizer,
    ) {}

    /**
     * @param array<mixed> $schema
     * @param list<string> $path     source keys from the root of the response down to this schema, `*` for list items and map values
     * @param bool         $omitNull whether the request leaves null members out, so an optional property is never sent as null
     *
     * @return list<Finding>
     */
    public function check(Direction $direction, ContractOperation $operation, ContractType $type, array $schema, string $pointer, array $path = [], bool $omitNull = false): array
    {
        [$target, $location] = $this->normalizer->locate($schema, $pointer);
        if ($this->normalizer->isComposed($target) || TypeKind::Mixed === $type->kind) {
            return [];
        }
        $members = $this->normalizer->unionMembers($target);
        if (null !== $members || TypeKind::Union === $type->kind) {
            return (new UnionRules($this->normalizer, $this->client->enums))->check($direction, $operation, $type, [$members, $target], $location, fn (ContractType $member, array $schema, string $pointer): array => $this->check($direction, $operation, $member, $schema, $pointer, $path, $omitNull));
        }

        return match (true) {
            null !== $type->items => $this->items($direction, $operation, $type, $target, $location, $path, $omitNull),
            TypeKind::Object === $type->kind && null !== $type->class => $this->object($direction, $operation, $type->class, $target, $location, $path, $omitNull),
            TypeKind::Enum === $type->kind && null !== $type->class => $this->enum($direction, $type->class, $target, $location),
            default => [],
        };
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $path
     *
     * @return list<Finding>
     */
    private function items(Direction $direction, ContractOperation $operation, ContractType $type, array $schema, string $pointer, array $path, bool $omitNull): array
    {
        [$inner, $segment] = TypeKind::List === $type->kind ? [$schema['items'] ?? null, '/items'] : [$schema['additionalProperties'] ?? null, '/additionalProperties'];

        if (!is_array($inner) || null === $type->items) {
            return [];
        }
        $itemPointer = $pointer.$segment;

        return [...$this->itemNullability($direction, $operation, $type->items, $inner, $itemPointer), ...$this->check($direction, $operation, $type->items, $inner, $itemPointer, [...$path, '*'], $omitNull)];
    }

    /**
     * @param class-string $class
     * @param array<mixed> $schema
     * @param list<string> $path
     *
     * @return list<Finding>
     */
    private function object(Direction $direction, ContractOperation $operation, string $class, array $schema, string $pointer, array $path, bool $omitNull): array
    {
        $object = $this->client->objects[$class] ?? null;
        $shape = $this->normalizer->properties($schema, Direction::Request === $direction ? 'readOnly' : 'writeOnly');
        // A response is mapped through #[MapKeys] and a request through the keys of its #[Body], so the place in the document matters there.
        $key = sprintf('%s|%s|%s', $direction->name, $class, $pointer);
        $mapped = self::mapped($direction, $operation);
        if ([] !== $mapped) {
            $key .= sprintf('|%s|%s', json_encode($mapped), implode('.', $path));
        }
        $cycle = sprintf('%s|%s|%s', $direction->name, $class, $pointer);
        if (null === $object || null === $shape || isset($this->seen[$key]) || isset($this->active[$cycle])) {
            return [];
        }
        $this->seen[$key] = true;
        $this->active[$cycle] = true;

        $keys = [];
        foreach (array_keys($shape['properties']) as $wireKey) {
            $wireKey = (string) $wireKey;
            $keys[$this->propertyName($direction, $operation, $path, $wireKey)] = $wireKey;
        }
        $findings = [];
        foreach ($object->properties as $property) {
            $wireKey = $keys[$property->name] ?? null;
            unset($keys[$property->name]);
            $findings = [...$findings, ...(null === $wireKey
                ? $this->unknownProperty($object, $property)
                : $this->property($direction, $operation, $object, $property, $shape, [$wireKey, $pointer, $path], $omitNull))];
        }

        unset($this->active[$cycle]);

        return [...$findings, ...$this->newProperties($direction, $object, $shape, array_values($keys), $pointer)];
    }

    /**
     * @param array{properties: array<array-key, array<mixed>>, required: list<string>, origins: array<string, string>} $shape
     * @param array{string, string, list<string>}                                                                       $where the wire key, the pointer of the object schema and the path to it
     *
     * @return list<Finding>
     */
    private function property(Direction $direction, ContractOperation $operation, ContractObject $object, ContractProperty $property, array $shape, array $where, bool $omitNull): array
    {
        [$wireKey, $pointer, $path] = $where;
        $schema = $shape['properties'][$wireKey];
        $location = self::locationOf($shape, $pointer, $wireKey);
        $symbol = self::symbol($object, $property);
        $findings = [];
        if (Direction::Response === $direction && $property->required && !in_array($wireKey, $shape['required'], true)) {
            $findings[] = $this->finding($object, Severity::Breaking, 'property-required', sprintf('%s is required, the spec does not list "%s" as required', $symbol, $wireKey), $location, $symbol);
        }
        if ($this->normalizer->isComposed($schema)) {
            return $findings;
        }
        $specType = $this->normalizer->type($schema);
        $fits = self::fits($direction, $property->type, $specType);
        if (!$fits) {
            $findings[] = $this->finding($object, Severity::Breaking, 'property-type', sprintf('%s is %s, the spec declares %s', $symbol, $property->type->label(), $specType->label()), $location, $symbol);

            return $findings;
        }
        $nullability = $this->nullability($direction, $property->type, $specType);
        $severity = self::nullableSeverity($direction, in_array($wireKey, $shape['required'], true), $omitNull);
        if (null !== $nullability && null !== $severity) {
            $findings[] = $this->finding($object, $severity, 'property-nullable', sprintf('%s is %s', $symbol, $nullability), $location, $symbol);
        }

        $nested = $this->check($direction, $operation, $property->type, $schema, $location, [...$path, Direction::Response === $direction ? $this->sourceKey($wireKey) : $property->name], $omitNull);

        return [...$findings, ...array_map(fn (Finding $finding): Finding => $this->ownedBy($finding, $operation, $object, $symbol), $nested)];
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<Finding>
     */
    private function itemNullability(Direction $direction, ContractOperation $operation, ContractType $item, array $schema, string $pointer): array
    {
        if ($this->normalizer->isComposed($schema)) {
            return [];
        }
        $specItem = $this->normalizer->type($schema);
        $message = $this->nullability($direction, $item, $specItem);

        return null === $message ? [] : [Finding::at(Severity::Warning, 'property-nullable', sprintf('Items are %s', $message), $operation, $pointer)];
    }

    /**
     * An optional request property is sent as null too, but a server is more likely to tolerate that than a missing
     * required value, and not at all when the request leaves null members out.
     */
    private static function nullableSeverity(Direction $direction, bool $required, bool $omitNull): ?Severity
    {
        if (Direction::Request !== $direction || $required) {
            return Severity::Warning;
        }

        return $omitNull ? null : Severity::Info;
    }

    private static function fits(Direction $direction, ContractType $client, ContractType $spec): bool
    {
        return Direction::Request === $direction ? TypeCompatibility::matches($client, $spec) : TypeCompatibility::accepts($client, $spec);
    }

    /**
     * A response may carry null where the DTO does not allow it. A request body sends null for a nullable property,
     * even where the property is optional, which a non-null schema rejects.
     */
    private function nullability(Direction $direction, ContractType $type, ContractType $specType): ?string
    {
        if (Direction::Response === $direction) {
            return $specType->nullable && !$type->nullable && TypeKind::Mixed !== $type->kind ? sprintf('%s, the spec allows null', $type->label()) : null;
        }

        return $type->nullable && !$specType->nullable && TypeKind::Mixed !== $specType->kind ? sprintf('%s, the spec does not allow null', $type->label()) : null;
    }

    /**
     * @return list<Finding>
     */
    private function unknownProperty(ContractObject $object, ContractProperty $property): array
    {
        $symbol = self::symbol($object, $property);

        return [$this->finding($object, Severity::Warning, 'property-missing-in-spec', sprintf('%s is not declared in the spec', $symbol), null, $symbol)];
    }

    /**
     * @param array{properties: array<array-key, array<mixed>>, required: list<string>, origins: array<string, string>} $shape
     * @param list<string>                                                                                              $wireKeys
     *
     * @return list<Finding>
     */
    private function newProperties(Direction $direction, ContractObject $object, array $shape, array $wireKeys, string $pointer): array
    {
        $findings = [];
        foreach ($wireKeys as $wireKey) {
            $location = self::locationOf($shape, $pointer, $wireKey);
            $required = Direction::Request === $direction && in_array($wireKey, $shape['required'], true);
            $findings[] = $required
                ? $this->finding($object, Severity::Breaking, 'required-property-missing', sprintf('%s has no property for required "%s"', ClassName::short($object->class), $wireKey), $location)
                : $this->finding($object, Severity::Info, 'new-property', sprintf('%s has no property for "%s"', ClassName::short($object->class), $wireKey), $location);
        }

        return $findings;
    }

    /**
     * @param array{properties: array<array-key, array<mixed>>, required: list<string>, origins: array<string, string>} $shape
     */
    private static function locationOf(array $shape, string $pointer, string $wireKey): string
    {
        return $shape['origins'][$wireKey] ?? sprintf('%s/properties/%s', $pointer, Pointer::escape($wireKey));
    }

    /**
     * @param class-string $class
     * @param array<mixed> $schema
     *
     * @return list<Finding>
     */
    private function enum(Direction $direction, string $class, array $schema, string $pointer): array
    {
        $enum = $this->client->enums[$class] ?? null;
        $key = sprintf('%s|%s|%s', $direction->name, $class, $pointer);
        if (null === $enum || !is_array($schema['enum'] ?? null) || isset($this->seen[$key])) {
            return [];
        }
        $this->seen[$key] = true;

        // A JSON value keeps its type, so the integer 1 and the string "1" differ there. In a query or path both are the text 1.
        $typed = !str_contains($pointer, '/parameters/');
        $specValues = array_filter($schema['enum'], is_scalar(...));
        // A string schema makes its values strings for an enum of strings, as the generator writes them, even where the spec lists numbers.
        if ('string' === SchemaType::of($schema)->name && is_string($enum->cases[0] ?? null)) {
            $specValues = array_map(strval(...), $specValues);
        }
        $specValues = self::byJson($specValues, $typed);
        $phpValues = self::byJson($enum->cases, $typed);
        $name = ClassName::short($class);
        $onlySpec = array_values(array_diff_key($specValues, $phpValues));
        $onlyPhp = array_values(array_diff_key($phpValues, $specValues));
        $findings = [];
        if ([] !== $onlySpec) {
            $findings[] = Direction::Response === $direction
                ? $this->finding($enum, Severity::Breaking, 'enum-value-missing', sprintf('%s has no case for %s, which the spec responds with', $name, self::quote($onlySpec)), $pointer)
                : $this->finding($enum, Severity::Info, 'enum-value-unused', sprintf('The spec accepts %s, %s has no case for it', self::quote($onlySpec), $name), $pointer);
        }
        if ([] !== $onlyPhp) {
            $findings[] = Direction::Request === $direction
                ? $this->finding($enum, Severity::Breaking, 'enum-value-unsupported', sprintf('%s sends %s, which the spec does not accept', $name, self::quote($onlyPhp)), $pointer)
                : $this->finding($enum, Severity::Info, 'enum-value-unused', sprintf('%s has %s, which the spec does not respond with', $name, self::quote($onlyPhp)), $pointer);
        }

        return $findings;
    }

    /**
     * The DTO property a spec key ends up in. A response is mapped as the runtime does: the key case first,
     * then `#[MapKeys]` by the path from the root, where `*` stands for a list index or a map key. A request keeps the names.
     *
     * @param list<string> $path
     */
    private function propertyName(Direction $direction, ContractOperation $operation, array $path, string $key): string
    {
        if (Direction::Request === $direction) {
            return self::propertyOf($operation, $path, $key);
        }
        $source = $this->sourceKey($key);
        $segments = [...$path, $source];
        foreach ($operation->mapKeys as $pattern => $target) {
            if (self::matches(explode('.', (string) $pattern), $segments)) {
                return $target;
            }
        }

        return $source;
    }

    /**
     * The property that is sent under the key: the one a #[Body] key names for this place, else the key itself.
     * A property the keys send under another name is not sent as `$key`, so nothing pairs with it.
     *
     * @param list<string> $path
     */
    private static function propertyOf(ContractOperation $operation, array $path, string $key): string
    {
        $renamedAway = false;
        foreach (self::mapped(Direction::Request, $operation) as $pattern => $sent) {
            $segments = explode('.', (string) $pattern);
            $property = array_pop($segments);
            if (!self::matches($segments, $path)) {
                continue;
            }
            if ($sent === $key) {
                return $property;
            }
            $renamedAway = $renamedAway || $property === $key;
        }

        return $renamedAway ? "<{$key}>" : $key;
    }

    /**
     * @return array<array-key, string> the map of the operation that renames keys in this direction
     */
    private static function mapped(Direction $direction, ContractOperation $operation): array
    {
        if (Direction::Response === $direction) {
            return $operation->mapKeys;
        }
        foreach ($operation->parameters as $parameter) {
            if (ParameterKind::Body === $parameter->kind) {
                return $parameter->bodyKeys;
            }
        }

        return [];
    }

    private function sourceKey(string $key): string
    {
        return $this->client->responseKeyCase->convert($key);
    }

    /**
     * @param list<string> $pattern
     * @param list<string> $segments
     */
    private static function matches(array $pattern, array $segments): bool
    {
        if (count($pattern) !== count($segments)) {
            return false;
        }
        foreach ($pattern as $index => $segment) {
            if ('*' !== $segment && $segment !== $segments[$index]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Findings on collection items are made for the method, but belong to the property whose list they are in.
     */
    private function ownedBy(Finding $finding, ContractOperation $operation, ContractObject $object, string $symbol): Finding
    {
        return $finding->symbol === $operation->symbol ? $this->finding($object, $finding->severity, $finding->code, $finding->message, $finding->specPointer, $symbol) : $finding;
    }

    private function finding(ContractObject|ContractEnum $source, Severity $severity, string $code, string $message, ?string $pointer, ?string $symbol = null): Finding
    {
        return new Finding($severity, $code, $message, $symbol ?? ClassName::short($source->class), $source->file, $source->line, $pointer, $source->class);
    }

    private static function symbol(ContractObject $object, ContractProperty $property): string
    {
        return sprintf('%s::$%s', ClassName::short($object->class), $property->name);
    }

    /**
     * @param array<array-key, scalar> $values
     *
     * @return array<string, string> the values by their comparison key, as shown in messages
     */
    private static function byJson(array $values, bool $typed): array
    {
        $byJson = [];
        foreach ($values as $value) {
            $shown = is_string($value) ? $value : (string) json_encode($value);
            $byJson[$typed ? (string) json_encode($value) : $shown] = $shown;
        }

        return $byJson;
    }

    /**
     * @param list<string> $values
     */
    private static function quote(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => '"'.$value.'"', $values));
    }
}
