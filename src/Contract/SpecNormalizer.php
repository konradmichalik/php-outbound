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

use KonradMichalik\Outbound\Codegen\SchemaComposition;
use KonradMichalik\Outbound\Spec\{Pointer, SpecContract};

use function array_filter;
use function array_slice;
use function array_values;
use function count;
use function is_array;
use function is_string;

/**
 * SpecNormalizer.
 *
 * Turns a schema of the spec into the same ContractType a ClientReader builds,
 * so both sides can be compared kind by kind. References to named schemas are
 * followed; objects keep the name of their schema.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SpecNormalizer
{
    private const MAX_DEPTH = 8;

    public function __construct(
        private SpecContract $spec,
    ) {}

    /**
     * @param array<mixed> $schema
     */
    public function type(array $schema, int $depth = 0): ContractType
    {
        if (is_string($schema['$ref'] ?? null)) {
            return $this->reference($schema['$ref'], $depth);
        }

        $schema = $this->merged($schema);
        $nullable = true === ($schema['nullable'] ?? false);
        $type = $schema['type'] ?? null;
        if (is_array($type)) {
            $names = array_values(array_filter($type, static fn (mixed $name): bool => 'null' !== $name && null !== $name));
            $nullable = $nullable || count($names) < count($type);
            $type = 1 === count($names) ? $names[0] : null;
        }

        $members = $this->unionMembers($schema);
        $result = null !== $members ? $this->union($members, $depth) : $this->ofType($schema, is_string($type) ? $type : null, $depth);

        return $result->withNullable($nullable || $result->nullable);
    }

    /**
     * Whether an `allOf` that could not be merged hides the real type, directly or behind a reference.
     *
     * @param array<mixed> $schema
     */
    public function isComposed(array $schema): bool
    {
        return isset($this->target($schema)['allOf']);
    }

    /**
     * The members of a `oneOf` or `anyOf`, `null` for any other schema.
     *
     * @param array<mixed> $schema
     *
     * @return list<array<mixed>>|null
     */
    public function unionMembers(array $schema): ?array
    {
        $target = $this->target($schema);
        $members = isset($target['allOf']) ? null : ($target['oneOf'] ?? $target['anyOf'] ?? null);

        return is_array($members) ? array_values(array_filter($members, is_array(...))) : null;
    }

    /**
     * The first reference on the way to a schema that spec:check cannot resolve, such as a reference to another document.
     *
     * @param array<mixed> $schema
     */
    public function unresolvedReference(array $schema): ?string
    {
        for ($depth = 0; $depth < self::MAX_DEPTH && is_string($schema['$ref'] ?? null); ++$depth) {
            $reference = $schema['$ref'];
            $schema = $this->named($reference);
            if (null === $schema) {
                return $reference;
            }
        }

        return is_string($schema['$ref'] ?? null) ? $schema['$ref'] : null;
    }

    /**
     * Follows references until a schema with content is reached and says where it lives.
     *
     * @param array<mixed> $schema
     *
     * @return array{array<mixed>, string} the schema and its JSON pointer
     */
    public function locate(array $schema, string $pointer): array
    {
        for ($depth = 0; $depth < self::MAX_DEPTH && null !== $reference = $this->referenceOf($schema); ++$depth) {
            $pointer = $reference;
            $schema = $this->named($pointer) ?? [];
        }

        return [$this->merged($schema, $pointer), $pointer];
    }

    /**
     * The properties of an object schema, `null` when it declares none.
     *
     * @param array<mixed> $schema
     * @param ?string      $skip   a flag such as `readOnly` that leaves a property out
     *
     * @return array{properties: array<array-key, array<mixed>>, required: list<string>, origins: array<string, string>}|null
     */
    public function properties(array $schema, ?string $skip = null): ?array
    {
        if (!is_array($schema['properties'] ?? null)) {
            return null;
        }
        $properties = [];
        foreach ($schema['properties'] as $name => $property) {
            $property = is_array($property) ? $property : [];
            if (null === $skip || (true !== ($property[$skip] ?? false) && true !== ($this->locate($property, '')[0][$skip] ?? false))) {
                $properties[$name] = $property;
            }
        }
        $required = is_array($schema['required'] ?? null) ? array_values(array_filter($schema['required'], is_string(...))) : [];

        return ['properties' => $properties, 'required' => $required, 'origins' => AllOfOrigins::read($schema)];
    }

    /**
     * @param array<mixed> $schema
     */
    private function ofType(array $schema, ?string $type, int $depth): ContractType
    {
        if (null === $type || $this->isComposed($schema)) {
            return new ContractType(TypeKind::Mixed);
        }
        if ('string' === $type && is_array($schema['enum'] ?? null)) {
            return new ContractType(TypeKind::Enum);
        }

        return match ($type) {
            'integer' => new ContractType(TypeKind::Integer),
            'number' => new ContractType(TypeKind::Number),
            'boolean' => new ContractType(TypeKind::Boolean),
            'string' => new ContractType('date-time' === ($schema['format'] ?? null) || 'date' === ($schema['format'] ?? null) ? TypeKind::DateTime : TypeKind::String),
            'array' => new ContractType(TypeKind::List, items: $this->type(is_array($schema['items'] ?? null) ? $schema['items'] : [], $depth + 1)),
            'object' => $this->object($schema, $depth),
            default => new ContractType(TypeKind::Mixed),
        };
    }

    /**
     * One type for the members of a `oneOf` or `anyOf`: a `null` member makes it nullable, a single member is that member, and a member of no known type leaves the union unknown.
     *
     * @param list<array<mixed>> $members
     */
    private function union(array $members, int $depth): ContractType
    {
        $specific = array_values(array_filter($members, static fn (array $member): bool => 'null' !== ($member['type'] ?? null)));

        return ContractType::union(array_map(fn (array $member): ContractType => $this->type($member, $depth + 1), $specific), count($specific) < count($members));
    }

    /**
     * @param array<mixed> $schema
     */
    private function object(array $schema, int $depth): ContractType
    {
        return match (true) {
            [] !== ($schema['properties'] ?? []) && is_array($schema['properties']) => new ContractType(TypeKind::Object),
            is_array($schema['additionalProperties'] ?? null) => new ContractType(TypeKind::Map, items: $this->type($schema['additionalProperties'], $depth + 1)),
            is_array($schema['properties'] ?? null) => new ContractType(TypeKind::Object),
            default => new ContractType(TypeKind::Array),
        };
    }

    private function reference(string $reference, int $depth): ContractType
    {
        $target = $this->named($reference);
        if (null === $target || $depth >= self::MAX_DEPTH) {
            return new ContractType(TypeKind::Mixed);
        }
        $type = $this->type($target, $depth + 1);

        return TypeKind::Object === $type->kind ? new ContractType(TypeKind::Object, $type->nullable, ref: $reference) : $type;
    }

    /**
     * An `allOf` is one schema of its members, the way the generator merges it, unless that would lose something: a `oneOf` or `anyOf`, a type list, a member that cannot be resolved.
     *
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function merged(array $schema, string $pointer = ''): array
    {
        if (!is_array($schema['allOf'] ?? null) || [] === $schema['allOf'] || $this->blocked($schema, 0)) {
            return $schema;
        }
        $merged = (new SchemaComposition($this->spec->schemas))->flatten($schema);

        return '' === $pointer ? $merged : [...$merged, AllOfOrigins::KEY => (new AllOfOrigins($this->named(...)))->of($schema, $pointer)];
    }

    /**
     * @param array<mixed> $schema
     */
    private function blocked(array $schema, int $depth): bool
    {
        if (isset($schema['oneOf']) || isset($schema['anyOf']) || is_array($schema['type'] ?? null) || $depth >= self::MAX_DEPTH) {
            return true;
        }
        foreach (is_array($schema['allOf'] ?? null) ? $schema['allOf'] : [] as $member) {
            $resolved = $this->member($member);
            if (null === $resolved || $this->blocked($resolved, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<mixed>|null the schema a member stands for, `null` when it is no schema or a reference leads nowhere
     */
    private function member(mixed $member): ?array
    {
        for ($depth = 0; $depth < self::MAX_DEPTH && is_array($member); ++$depth) {
            if (!is_string($member['$ref'] ?? null)) {
                return $member;
            }
            $member = $this->named($member['$ref']);
        }

        return null;
    }

    /**
     * @param array<mixed> $schema
     */
    private function referenceOf(array $schema): ?string
    {
        return is_string($schema['$ref'] ?? null) ? $schema['$ref'] : SchemaComposition::reference($schema);
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function target(array $schema): array
    {
        return $this->locate($schema, '')[0];
    }

    /**
     * @return array<mixed>|null
     */
    private function named(string $reference): ?array
    {
        $tokens = Pointer::tokens($reference);

        return null !== $tokens && 3 === count($tokens) && ['components', 'schemas'] === array_slice($tokens, 0, 2) ? ($this->spec->schemas[$tokens[2]] ?? null) : null;
    }
}
