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

namespace KonradMichalik\Outbound\Codegen;

use function array_filter;
use function array_key_first;
use function array_values;
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;

/**
 * SchemaType.
 *
 * OpenAPI 3.1 lists the types of a schema (`[integer, "null"]`), 3.0 marks it with `nullable: true`.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SchemaType
{
    private const array FORMATS = ['int32' => 'integer', 'int64' => 'integer', 'float' => 'number', 'double' => 'number'];

    /**
     * @param ?string $name the single non-null type, `null` when the schema names several or none
     */
    private function __construct(
        public ?string $name,
        public bool $nullable,
    ) {}

    public function nullableType(string $phpType): string
    {
        return $this->nullable ? PhpType::nullable($phpType) : $phpType;
    }

    /**
     * @param array<mixed> $schema
     */
    public static function of(array $schema): self
    {
        $nullable = true === ($schema['nullable'] ?? false);
        $type = $schema['type'] ?? self::implied($schema);
        if (null === $type) {
            return new self(null, $nullable);
        }
        $type = is_array($type) ? $type : [is_string($type) ? $type : 'string'];
        $names = array_values(array_filter($type, static fn (mixed $name): bool => is_string($name) && 'null' !== $name));

        return new self(1 === count($names) ? $names[0] : null, $nullable || count($names) < count($type));
    }

    /**
     * The type a schema without `type` stands for by what it declares, `null` when it declares nothing that tells.
     *
     * @param array<mixed> $schema
     */
    private static function implied(array $schema): ?string
    {
        return match (true) {
            isset($schema['properties']) || isset($schema['additionalProperties']) => 'object',
            isset($schema['items']) => 'array',
            is_array($schema['enum'] ?? null) => self::ofValues($schema['enum']),
            is_string($schema['format'] ?? null) => self::FORMATS[$schema['format']] ?? 'string',
            default => null,
        };
    }

    /**
     * The one JSON type of the values, a mix of integers and floats being a number. `null` for values of several types.
     *
     * @param array<mixed> $values
     */
    private static function ofValues(array $values): ?string
    {
        $types = [];
        foreach ($values as $value) {
            $types[match (true) {
                null === $value => 'null',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_bool($value) => 'boolean',
                is_string($value) => 'string',
                default => 'other',
            }] = true;
        }
        unset($types['null']);
        if (isset($types['integer'], $types['number']) && 2 === count($types)) {
            return 'number';
        }

        return 1 === count($types) ? array_key_first($types) : null;
    }
}
