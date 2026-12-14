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

use KonradMichalik\Outbound\Spec\SpecContract;

use function array_filter;
use function array_values;
use function count;
use function is_array;
use function is_string;
use function str_starts_with;
use function strlen;
use function substr;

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
    private const COMPOSITION = ['oneOf', 'anyOf', 'allOf'];
    private const SCHEMA_REFERENCE = '#/components/schemas/';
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

        $nullable = true === ($schema['nullable'] ?? false);
        $type = $schema['type'] ?? null;
        if (is_array($type)) {
            $names = array_values(array_filter($type, static fn (mixed $name): bool => 'null' !== $name));
            $nullable = $nullable || count($names) < count($type);
            $type = 1 === count($names) ? $names[0] : null;
        }

        return $this->ofType($schema, is_string($type) ? $type : null, $depth)->withNullable($nullable);
    }

    /**
     * Whether `oneOf`, `anyOf` or `allOf` hides the real type, directly or behind a reference.
     *
     * @param array<mixed> $schema
     */
    public function isComposed(array $schema): bool
    {
        $target = $this->target($schema);
        foreach (self::COMPOSITION as $keyword) {
            if (isset($target[$keyword])) {
                return true;
            }
        }

        return false;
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
     * @param array<mixed> $schema
     */
    private function object(array $schema, int $depth): ContractType
    {
        return match (true) {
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
     * Follows references until a schema with content is reached.
     *
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function target(array $schema): array
    {
        for ($depth = 0; $depth < self::MAX_DEPTH && is_string($schema['$ref'] ?? null); ++$depth) {
            $schema = $this->named($schema['$ref']) ?? [];
        }

        return $schema;
    }

    /**
     * @return array<mixed>|null
     */
    private function named(string $reference): ?array
    {
        return str_starts_with($reference, self::SCHEMA_REFERENCE) ? ($this->spec->schemas[substr($reference, strlen(self::SCHEMA_REFERENCE))] ?? null) : null;
    }
}
