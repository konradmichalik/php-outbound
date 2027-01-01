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

use function array_key_exists;
use function array_map;
use function array_merge;
use function array_push;
use function array_shift;
use function in_array;
use function is_array;
use function is_string;

/**
 * SchemaReferences.
 *
 * Reads a part of a spec for the components it refers to and for `readOnly` and `writeOnly` flags, on a property or on
 * a component that a property refers to. It does not follow a reference.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SchemaReferences
{
    /** The keys that hold values of the API, no schema. */
    private const array VALUES = ['example', 'examples', 'default', 'enum', 'const'];

    /**
     * @param array<array-key, array<string, mixed>> $schemas
     */
    public function __construct(private array $schemas) {}

    /**
     * @param array<mixed> $node
     *
     * @return array{0: bool, 1: list<string>} whether a flag is set, and the names of the components the node refers to
     */
    public function of(array $node): array
    {
        $flagged = false;
        $references = [];
        foreach ($node as $key => $value) {
            [$flag, $names] = $this->entry((string) $key, $value);
            $flagged = $flagged || $flag;
            array_push($references, ...$names);
        }

        return [$flagged, $references];
    }

    /**
     * The components that the schemas use as a type, and those that these use in turn. A member that `allOf` merges is
     * no type: its properties become the ones of the schema that merges it, so what it refers to counts, it does not.
     *
     * @param list<array<mixed>> $roots
     *
     * @return array<string, true>
     */
    public function used(array $roots): array
    {
        $queue = [];
        foreach ($roots as $root) {
            array_push($queue, ...$this->typeReferences($root, []));
        }
        $used = [];
        while (null !== $name = array_shift($queue)) {
            if (!isset($used[$name]) && array_key_exists($name, $this->schemas)) {
                $used[$name] = true;
                array_push($queue, ...$this->typeReferences($this->schemas[$name], []));
            }
        }

        return $used;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $merging the components being merged on the way down, a cycle ends the walk
     *
     * @return list<string>
     */
    private function typeReferences(array $node, array $merging): array
    {
        $composed = is_array($node['allOf'] ?? null) && null === SchemaComposition::reference($node);
        $references = [];
        foreach ($node as $key => $value) {
            array_push($references, ...$this->typeEntry((string) $key, $value, $composed, $merging));
        }

        return $references;
    }

    /**
     * @param list<string> $merging
     *
     * @return list<string>
     */
    private function typeEntry(string $key, mixed $value, bool $composed, array $merging): array
    {
        if (in_array($key, self::VALUES, true)) {
            return [];
        }
        if ('$ref' === $key && is_string($value)) {
            return [TypeResolver::referenceName($value)];
        }
        if (!is_array($value)) {
            return [];
        }
        if ('allOf' === $key && $composed) {
            return array_merge([], ...array_map(fn (mixed $member): array => $this->merged($member, $merging), $value));
        }

        return $this->typeReferences($value, $merging);
    }

    /**
     * @param list<string> $merging
     *
     * @return list<string>
     */
    private function merged(mixed $member, array $merging): array
    {
        if (!is_array($member)) {
            return [];
        }
        if (!is_string($member['$ref'] ?? null)) {
            return $this->typeReferences($member, $merging);
        }
        $name = TypeResolver::referenceName($member['$ref']);

        return !in_array($name, $merging, true) && array_key_exists($name, $this->schemas) ? $this->typeReferences($this->schemas[$name], [...$merging, $name]) : [];
    }

    /**
     * Whether a schema is flagged as read-only or write-only itself.
     *
     * @param array<mixed> $schema
     */
    private static function isFlagged(array $schema): bool
    {
        return true === ($schema['readOnly'] ?? false) || true === ($schema['writeOnly'] ?? false);
    }

    /**
     * @return array{0: bool, 1: list<string>}
     */
    private function entry(string $key, mixed $value): array
    {
        if (in_array($key, self::VALUES, true)) {
            return [false, []];
        }
        if ('$ref' === $key && is_string($value)) {
            $name = TypeResolver::referenceName($value);

            return [self::isFlagged($this->schemas[$name] ?? []), [$name]];
        }
        if (is_array($value)) {
            return $this->of($value);
        }

        return [in_array($key, ['readOnly', 'writeOnly'], true) && true === $value, []];
    }
}
