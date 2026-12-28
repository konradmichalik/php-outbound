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

use ArrayObject;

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
 * With `request`, the same walk names the property paths of a request body and the key to send for each.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ResponseKeys
{
    /**
     * @param array<array<string, mixed>> $schemas the component schemas by name
     * @param ArrayObject<string, true>   $clashes the paths `clashes()` collects while the walk runs
     * @param ArrayObject<string, true>   $cycles  the components `cycles()` collects while the walk runs
     * @param bool                        $probe   set for the walk that looks below a cycle, which does not look again
     */
    public function __construct(
        private array $schemas,
        private bool $request = false,
        private ArrayObject $clashes = new ArrayObject(),
        private ArrayObject $cycles = new ArrayObject(),
        private bool $probe = false,
        private WalkBudget $budget = new WalkBudget(),
    ) {}

    /**
     * The components that refer to themselves and rename a key. A path cannot name the levels below the first one, so
     * the rename is only made there.
     *
     * @param ?array<mixed> $schema the schema of the success response or request body
     *
     * @return list<string>
     */
    public function cycles(?array $schema): array
    {
        $this->cycles->exchangeArray([]);
        if (null !== $schema) {
            $this->renamed($schema, '', [], true);
        }

        return array_keys($this->cycles->getArrayCopy());
    }

    /**
     * The paths at which variants of a `oneOf` or `anyOf` rename a key to different property names. A key maps to
     * one property name, so only the first variant is served there.
     *
     * @param ?array<mixed> $schema the schema of the success response
     *
     * @return list<string>
     */
    public function clashes(?array $schema): array
    {
        $this->clashes->exchangeArray([]);
        if (null !== $schema) {
            $this->renamed($schema, '', [], true);
        }

        return array_keys($this->clashes->getArrayCopy());
    }

    /**
     * @param ?array<mixed> $schema the schema of the success response
     */
    public function attribute(?array $schema): string
    {
        $renamed = null === $schema ? [] : $this->renamed($schema, '', [], true);
        if ([] === $renamed) {
            return '';
        }

        return sprintf("    #[Outbound\\MapKeys([%s])]\n", self::map($renamed));
    }

    /**
     * @param ?array<mixed> $schema the schema of the request body
     */
    public function bodyArguments(?array $schema): string
    {
        $renamed = null === $schema ? [] : $this->renamed($schema, '', [], true);

        return [] === $renamed ? '' : sprintf('mapKeys: [%s]', self::map($renamed));
    }

    /**
     * @param array<string, string> $renamed
     */
    private static function map(array $renamed): string
    {
        return implode(', ', array_map(
            static fn (string $path, string $name): string => var_export($path, true).' => '.var_export($name, true),
            array_keys($renamed),
            $renamed,
        ));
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
            return $this->reference($schema['$ref'], $prefix, $seen);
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
     * @param list<string> $seen
     *
     * @return array<string, string>
     */
    private function reference(string $reference, string $prefix, array $seen): array
    {
        $name = substr($reference, (int) strrpos($reference, '/') + 1);
        if (!isset($this->schemas[$name])) {
            return [];
        }
        if (!in_array($name, $seen, true)) {
            $this->budget->follow();

            return $this->renamed($this->schemas[$name], $prefix, [...$seen, $name], false);
        }
        if (!$this->probe && $this->loses($name)) {
            $this->cycles[$name] = true;
        }

        return [];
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
            $own = is_array($variant) ? $this->renamed($variant, $prefix, $seen, true) : [];
            foreach ($own as $path => $name) {
                if (isset($renamed[$path]) && $renamed[$path] !== $name) {
                    $this->clashes[$path] = true;
                }
            }
            $renamed += $own;
        }

        return $renamed;
    }

    /**
     * Whether anything below the component is renamed, which a path of this walk cannot reach through its own cycle.
     */
    private function loses(string $name): bool
    {
        return [] !== (new self($this->schemas, $this->request, probe: true, budget: $this->budget))->renamed($this->schemas[$name], '', [$name], false);
    }

    /**
     * A dot is the path separator and a star the wildcard, so neither can be named in a response path. A request path names properties, which are PHP names.
     */
    private function nameable(string $key): bool
    {
        return $this->request || !(str_contains($key, '.') || str_contains($key, '*'));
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
            if (!is_array($property) || !$this->nameable($key)) {
                continue;
            }
            // A request path is made of the property names, the response path of the keys.
            [$segment, $value] = $this->request ? [$names[$key], $key] : [$key, $names[$key]];
            if ($key !== $names[$key]) {
                $renamed[$prefix.$segment] = $value;
            }
            $renamed += $this->renamed($property, $prefix.$segment.'.', $seen, true);
        }

        return $renamed;
    }
}
