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

namespace KonradMichalik\Outbound\Spec;

use function array_map;
use function count;
use function is_array;
use function is_string;
use function preg_replace;
use function sprintf;
use function str_starts_with;
use function strtolower;

/**
 * LocalRefs.
 *
 * A schema may point into the document anywhere, not only to `#/components/schemas/`, for example
 * to the property of another response. Generators and checks only know components, so such a target
 * becomes a component of its own and the reference is rewritten. Every reference to one target
 * shares one component.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class LocalRefs
{
    private const COMPONENTS = '#/components/schemas/';
    private const MAX_DEPTH = 8;

    /** @var array<string, string> reference => component name */
    private array $names = [];

    /** @var array<string, array<mixed>> */
    private array $hoisted = [];

    /** @var array<string, int|string> names in use by their lowercased form, which is how classes clash */
    private array $taken = [];

    /**
     * @param array<mixed>            $document
     * @param array<array-key, mixed> $components the schemas of `components`
     */
    public function __construct(
        private readonly array $document,
        array $components,
    ) {
        foreach ($components as $name => $_) {
            $this->taken[strtolower((string) $name)] = $name;
        }
    }

    /**
     * @return array<string, array<mixed>> the components made from references into the document
     */
    public function hoisted(): array
    {
        return $this->hoisted;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<mixed> the schema with every reference into the document turned into a component reference
     */
    public function schema(array $schema, int $depth = 0): array
    {
        if (is_string($schema['$ref'] ?? null)) {
            return [...$schema, '$ref' => $this->component($schema['$ref'], $depth)];
        }
        foreach (['items', 'additionalProperties', 'not'] as $keyword) {
            $schema = $this->within($schema, $keyword, false, $depth);
        }
        foreach (['properties', 'allOf', 'oneOf', 'anyOf'] as $keyword) {
            $schema = $this->within($schema, $keyword, true, $depth);
        }

        return $schema;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function within(array $schema, string $keyword, bool $many, int $depth): array
    {
        $value = $schema[$keyword] ?? null;
        if (!is_array($value)) {
            return $schema;
        }
        $schema[$keyword] = $many
            ? array_map(fn (mixed $member): mixed => is_array($member) ? $this->schema($member, $depth) : $member, $value)
            : $this->schema($value, $depth);

        return $schema;
    }

    private function component(string $reference, int $depth): string
    {
        if (str_starts_with($reference, self::COMPONENTS) || $depth >= self::MAX_DEPTH) {
            return $reference;
        }
        if (isset($this->names[$reference])) {
            return self::COMPONENTS.$this->names[$reference];
        }
        $target = Pointer::resolve($this->document, $reference);
        if (!is_array($target)) {
            return $reference;
        }
        if (is_string($target['$ref'] ?? null)) {
            return $this->component($target['$ref'], $depth + 1);
        }

        $name = $this->name($reference);
        $this->names[$reference] = $name;
        $this->hoisted[$name] = $this->schema($target, $depth + 1);

        return self::COMPONENTS.$name;
    }

    /**
     * The last token of the reference, made unique among the components.
     */
    private function name(string $reference): string
    {
        $tokens = Pointer::tokens($reference) ?? [];
        $base = (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $tokens[count($tokens) - 1] ?? '');
        $base = '' === $base ? 'schema' : $base;
        $name = $base;
        for ($index = 2; isset($this->taken[strtolower($name)]); ++$index) {
            $name = sprintf('%s%d', $base, $index);
        }
        $this->taken[strtolower($name)] = $name;

        return $name;
    }
}
