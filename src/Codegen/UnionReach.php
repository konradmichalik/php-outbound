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
use function array_key_exists;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function is_string;

/**
 * UnionReach.
 *
 * The discriminated components a schema reaches, through references, properties, items and the members of a composition.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class UnionReach
{
    /**
     * @param array<array<string, mixed>> $schemas the component schemas by name
     * @param array<string, mixed>        $unions  the discriminated components by name
     */
    public function __construct(
        private array $schemas,
        private array $unions,
    ) {}

    /**
     * @param array<mixed>|null $schema
     *
     * @return list<string>
     */
    public function of(?array $schema): array
    {
        $seen = [];

        return array_values(array_unique($this->walk($schema ?? [], $seen)));
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $seen   the components on the way down, a cycle ends the walk
     *
     * @return list<string>
     */
    private function walk(array $schema, array &$seen): array
    {
        $reference = is_string($schema['$ref'] ?? null) ? DiscriminatedUnion::last($schema['$ref']) : null;
        if (null !== $reference) {
            if (in_array($reference, $seen, true) || !array_key_exists($reference, $this->schemas)) {
                return [];
            }
            $seen[] = $reference;

            return [...(array_key_exists($reference, $this->unions) ? [$reference] : []), ...$this->walk($this->schemas[$reference], $seen)];
        }
        $found = [];
        foreach ($this->children($schema) as $child) {
            $found = [...$found, ...$this->walk($child, $seen)];
        }

        return $found;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<array<mixed>>
     */
    private function children(array $schema): array
    {
        $groups = [array_filter([$schema['items'] ?? null, $schema['additionalProperties'] ?? null], is_array(...))];
        foreach (['properties', 'allOf', 'oneOf', 'anyOf'] as $key) {
            $groups[] = is_array($schema[$key] ?? null) ? array_values($schema[$key]) : [];
        }

        return array_values(array_filter(array_merge(...$groups), is_array(...)));
    }
}
