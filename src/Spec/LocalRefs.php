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
use function ltrim;
use function preg_match;
use function preg_replace;
use function sprintf;
use function strtolower;

/**
 * LocalRefs.
 *
 * A schema may point into the document anywhere, not only to a schema of `#/components/schemas/`, for
 * example to the property of another response. Generators and checks only know components, so such a
 * target becomes a component of its own and the reference is rewritten. Every reference to one target
 * shares one component. Only the keywords the generator and the checks read are walked.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class LocalRefs
{
    private const string COMPONENTS = '#/components/schemas/';

    /** @var array<string, string> reference => component name */
    private array $names = [];

    /** @var array<string, array<mixed>> */
    private array $hoisted = [];

    /** @var array<string, string> names in use, by the form in which generated classes clash */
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
            $this->reserve((string) $name);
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
    public function schema(array $schema): array
    {
        if (is_string($schema['$ref'] ?? null)) {
            return [...$schema, '$ref' => $this->component($schema['$ref'])];
        }
        foreach (['items', 'additionalProperties'] as $keyword) {
            $schema = $this->within($schema, $keyword, false);
        }
        foreach (['properties', 'allOf', 'oneOf', 'anyOf'] as $keyword) {
            $schema = $this->within($schema, $keyword, true);
        }

        return $schema;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<mixed>
     */
    private function within(array $schema, string $keyword, bool $many): array
    {
        $value = $schema[$keyword] ?? null;
        if (!is_array($value)) {
            return $schema;
        }
        $schema[$keyword] = $many
            ? array_map(fn (mixed $member): mixed => is_array($member) ? $this->schema($member) : $member, $value)
            : $this->schema($value);

        return $schema;
    }

    /**
     * Follows a chain of references to its end: a component, a target that becomes one, or a loop or a
     * dead end, which stay as they are.
     */
    private function component(string $reference): string
    {
        $seen = [];
        while (!self::isComponent($reference) && !isset($seen[$reference])) {
            $seen[$reference] = $reference;
            if (isset($this->names[$reference])) {
                return self::COMPONENTS.$this->names[$reference];
            }
            $target = Pointer::resolve($this->document, $reference);
            if (!is_array($target)) {
                return $reference;
            }
            if (!is_string($target['$ref'] ?? null)) {
                return $this->hoist($reference, $target);
            }
            $reference = $target['$ref'];
        }

        return $reference;
    }

    /**
     * @param array<mixed> $target
     */
    private function hoist(string $reference, array $target): string
    {
        $name = $this->name($reference);
        $this->names[$reference] = $name;
        $this->hoisted[$name] = $this->schema($target);

        return self::COMPONENTS.$name;
    }

    /**
     * A schema directly below `components/schemas`, not something inside of one.
     */
    private static function isComponent(string $reference): bool
    {
        $tokens = Pointer::tokens($reference);

        return null !== $tokens && 3 === count($tokens) && 'components' === $tokens[0] && 'schemas' === $tokens[1];
    }

    /**
     * The last token of the reference, made unique among the components.
     */
    private function name(string $reference): string
    {
        $tokens = Pointer::tokens($reference) ?? [];
        $base = (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $tokens[count($tokens) - 1] ?? '');
        // A name without a letter, such as the status code `200`, would become the same class as every other.
        $base = 1 === preg_match('/[A-Za-z]/', $base) ? $base : 'schema'.$base;
        $name = $base;
        for ($index = 2; isset($this->taken[self::classKey($name)]); ++$index) {
            $name = sprintf('%s%d', $base, $index);
        }
        $this->reserve($name);

        return $name;
    }

    private function reserve(string $name): void
    {
        $this->taken[self::classKey($name)] = $name;
    }

    /**
     * What the generator makes of a name: its letters and digits without leading digits, and PHP does not tell
     * classes apart by case.
     */
    private static function classKey(string $name): string
    {
        return strtolower(ltrim((string) preg_replace('/[^A-Za-z0-9]/', '', $name), '0123456789'));
    }
}
