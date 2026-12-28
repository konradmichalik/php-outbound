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

use function array_diff_key;
use function array_filter;
use function array_key_exists;
use function array_map;
use function array_replace;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function strrpos;
use function substr;

/**
 * SchemaComposition.
 *
 * allOf has no PHP counterpart: the members are added into one object schema, a later member wins where
 * two of them declare the same property or key. A member of another type than object makes the result that
 * type instead, and a oneOf or anyOf inside the members is not followed.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SchemaComposition
{
    /**
     * @param array<array<string, mixed>> $schemas the component schemas by name
     */
    public function __construct(
        private array $schemas,
        private WalkBudget $budget = new WalkBudget(),
    ) {}

    /**
     * The schema a lone `allOf: [$ref]` stands for, which is how a description or a nullable is put next to a reference.
     *
     * @param array<mixed> $schema
     */
    public static function reference(array $schema): ?string
    {
        $members = $schema['allOf'] ?? null;
        $reference = is_array($members) && 1 === count($members) && is_array($members[0]) ? ($members[0]['$ref'] ?? null) : null;

        return is_string($reference) && !array_key_exists('properties', $schema) ? $reference : null;
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $seen   the components on the way down, a cycle ends the walk
     *
     * @return array<mixed> the schema without allOf
     */
    public function flatten(array $schema, array $seen = []): array
    {
        if (!is_array($schema['allOf'] ?? null)) {
            return $schema;
        }
        $members = array_map(
            fn (mixed $member): array => $this->resolve($member, $seen),
            [...$schema['allOf'], array_diff_key($schema, ['allOf' => true])],
        );
        foreach ($members as $member) {
            if (is_string($member['type'] ?? null) && 'object' !== $member['type']) {
                return array_replace(...array_map(static fn (array $m): array => array_diff_key($m, ['oneOf' => true, 'anyOf' => true]), $members));
            }
        }
        $properties = [];
        $required = [];
        $merged = ['type' => 'object'];
        foreach ($members as $member) {
            $properties = array_replace($properties, (array) ($member['properties'] ?? []));
            $required = [...$required, ...array_values(array_filter((array) ($member['required'] ?? []), is_string(...)))];
            $merged = array_replace($merged, array_diff_key($member, ['allOf' => true, 'oneOf' => true, 'anyOf' => true, 'properties' => true, 'required' => true, 'type' => true]));
        }
        $merged['properties'] = $properties;
        $merged['required'] = array_values(array_unique($required));

        return $merged;
    }

    /**
     * @param list<string> $seen
     *
     * @return array<mixed>
     */
    private function resolve(mixed $member, array $seen): array
    {
        if (!is_array($member)) {
            return [];
        }
        if (is_string($member['$ref'] ?? null)) {
            $name = substr($member['$ref'], (int) strrpos($member['$ref'], '/') + 1);
            $this->budget->follow();

            return isset($this->schemas[$name]) && !in_array($name, $seen, true) ? $this->resolve($this->schemas[$name], [...$seen, $name]) : [];
        }

        return $this->flatten($member, $seen);
    }
}
