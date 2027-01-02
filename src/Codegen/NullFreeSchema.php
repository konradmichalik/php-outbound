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

use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function in_array;
use function is_array;
use function is_string;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * NullFreeSchema.
 *
 * Tells whether a schema allows `null` nowhere in its tree, following `$ref`s into the
 * components. Such a request body can safely leave out its `null` members. A reference
 * that cannot be resolved counts as nullable, because nothing is known about it.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class NullFreeSchema
{
    private const string REF_PREFIX = '#/components/schemas/';
    private const array LISTS = ['properties', 'patternProperties', 'prefixItems', 'allOf', 'oneOf', 'anyOf'];
    private const array SINGLES = ['items', 'additionalProperties'];

    /**
     * @param array<array-key, mixed> $components
     */
    public function __construct(private array $components, private WalkBudget $budget = new WalkBudget()) {}

    /**
     * @param array<mixed> $schema
     */
    public function bodyOption(array $schema): string
    {
        return $this->check($schema) ? 'omitNull: true' : '';
    }

    /**
     * @param array<mixed>          $schema
     * @param array<string, string> $visited
     */
    private function check(array $schema, array $visited = []): bool
    {
        if (SchemaType::of($schema)->nullable) {
            return false;
        }
        $reference = $schema['$ref'] ?? null;
        if (is_string($reference)) {
            $name = str_starts_with($reference, self::REF_PREFIX) ? substr($reference, strlen(self::REF_PREFIX)) : null;
            if (null === $name || !is_array($this->components[$name] ?? null)) {
                return false;
            }
            if (isset($visited[$name])) {
                return true;
            }
            $this->budget->follow();

            return $this->check($this->components[$name], $visited + [$name => $name]);
        }
        if ($this->allowsNull($schema)) {
            return false;
        }

        return $this->children($schema, $visited);
    }

    /**
     * A schema that names no type, reference, composition or enum accepts anything, `null` included.
     *
     * @param array<mixed> $schema
     */
    private function allowsNull(array $schema): bool
    {
        $constrained = array_intersect_key($schema, array_flip(['type', 'allOf', 'oneOf', 'anyOf', 'enum', 'const']));

        return [] === $constrained
            || true === ($schema['additionalProperties'] ?? null)
            || in_array(null, (array) ($schema['enum'] ?? []), true)
            || (array_key_exists('const', $schema) && null === $schema['const']);
    }

    /**
     * @param array<mixed>          $schema
     * @param array<string, string> $visited
     */
    private function children(array $schema, array $visited): bool
    {
        foreach ($this->subschemas($schema) as $child) {
            if (!$this->check($child, $visited)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<array<mixed>>
     */
    private function subschemas(array $schema): array
    {
        $found = [];
        foreach (array_intersect_key($schema, array_flip([...self::LISTS, ...self::SINGLES])) as $key => $value) {
            foreach (is_array($value) && in_array($key, self::LISTS, true) ? $value : [$value] as $child) {
                if (is_array($child)) {
                    $found[] = $child;
                }
            }
        }

        return $found;
    }
}
