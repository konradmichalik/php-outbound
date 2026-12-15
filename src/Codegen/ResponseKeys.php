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

use function array_keys;
use function array_map;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;
use function str_contains;
use function strrpos;
use function substr;
use function var_export;

/**
 * ResponseKeys.
 *
 * A DTO property carries the name of its key, which only works where the key is a valid PHP name.
 * For all others the generated method maps the response key onto the property.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ResponseKeys
{
    /**
     * @param array<array<string, mixed>> $schemas the component schemas by name
     */
    public function __construct(
        private array $schemas,
    ) {}

    /**
     * @param ?array<mixed> $schema the schema of the success response
     */
    public function attribute(?array $schema): string
    {
        $renamed = null === $schema ? [] : $this->renamed($schema, '', [], true);
        if ([] === $renamed) {
            return '';
        }

        return sprintf("    #[Outbound\\MapKeys([%s])]\n", implode(', ', array_map(
            static fn (string $path, string $name): string => var_export($path, true).' => '.var_export($name, true),
            array_keys($renamed),
            $renamed,
        )));
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $seen   the component schemas on the way down, a cycle ends the walk
     * @param bool         $inline false for a component schema, which always becomes a DTO
     *
     * @return array<string, string> path of the response key => property name
     */
    private function renamed(array $schema, string $prefix, array $seen, bool $inline): array
    {
        $schema = $this->flattened($schema);
        $variants = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        if (is_array($variants)) {
            return $this->variants($variants, $prefix, $seen);
        }
        if (is_string($schema['$ref'] ?? null)) {
            $name = substr($schema['$ref'], (int) strrpos($schema['$ref'], '/') + 1);

            return isset($this->schemas[$name]) && !in_array($name, $seen, true) ? $this->renamed($this->schemas[$name], $prefix, [...$seen, $name], false) : [];
        }
        $renamed = [];
        foreach (['items', 'additionalProperties'] as $member) {
            if (is_array($schema[$member] ?? null)) {
                $renamed += $this->renamed($schema[$member], $prefix.'*.', $seen, true);
            }
        }

        // An inline object with additionalProperties is generated as an array, whose keys are data and no properties.
        return $inline && is_array($schema['additionalProperties'] ?? null) ? $renamed : $renamed + $this->properties($schema, $prefix, $seen);
    }

    /**
     * The schema with an allOf merged, a lone `allOf: [$ref]` is that reference.
     *
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function flattened(array $schema): array
    {
        $reference = SchemaComposition::reference($schema);

        return null === $reference ? (new SchemaComposition($this->schemas))->flatten($schema) : ['$ref' => $reference];
    }

    /**
     * @param array<mixed> $variants
     * @param list<string> $seen
     *
     * @return array<string, string>
     */
    private function variants(array $variants, string $prefix, array $seen): array
    {
        $renamed = [];
        foreach ($variants as $variant) {
            $renamed += is_array($variant) ? $this->renamed($variant, $prefix, $seen, true) : [];
        }

        return $renamed;
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $seen
     *
     * @return array<string, string>
     */
    private function properties(array $schema, string $prefix, array $seen): array
    {
        $names = PropertyNames::of($schema);
        $renamed = [];
        foreach ((array) ($schema['properties'] ?? []) as $key => $property) {
            $key = (string) $key;
            // A dot is the path separator and a star the wildcard, so neither can be named in a path.
            if (!is_array($property) || str_contains($key, '.') || str_contains($key, '*')) {
                continue;
            }
            if ($key !== $names[$key]) {
                $renamed[$prefix.$key] = $names[$key];
            }
            $renamed += $this->renamed($property, $prefix.$key.'.', $seen, true);
        }

        return $renamed;
    }
}
