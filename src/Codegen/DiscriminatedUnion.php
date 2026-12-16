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

use function array_diff;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function strrchr;

/**
 * DiscriminatedUnion.
 *
 * A component schema that is a oneOf or anyOf of component objects with a `discriminator` becomes an interface the
 * variants implement, and a resolver names the class a response maps to by the value of the discriminator property.
 * Anything else stays a plain union: a member that is no component object, a property name that is no PHP name.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class DiscriminatedUnion
{
    /**
     * @param array<array<string, mixed>> $schemas the component schemas by name
     */
    public function __construct(
        private array $schemas,
    ) {}

    /**
     * @return array<string, array{property: string, variants: array<string, string>}> the discriminated unions by component name
     */
    public function all(): array
    {
        $unions = [];
        foreach (array_keys($this->schemas) as $name) {
            $union = $this->of((string) $name);
            if (null !== $union) {
                $unions[(string) $name] = $union;
            }
        }

        return $unions;
    }

    /**
     * @return array{property: string, variants: array<string, string>}|null the discriminator property and the component by value
     */
    public function of(string $name): ?array
    {
        $schema = $this->schemas[$name] ?? null;
        $property = is_array($schema) && true !== ($schema['nullable'] ?? null) ? $this->property($schema) : null;
        $components = is_array($schema) ? $this->components($schema) : null;
        if (null === $property || null === $components) {
            return null;
        }

        return ['property' => $property, 'variants' => $this->values((array) ($schema['discriminator'] ?? []), $components)];
    }

    public static function last(string $reference): string
    {
        return ltrim((string) strrchr('/'.$reference, '/'), '/');
    }

    /**
     * @param array<mixed> $schema
     */
    private function property(array $schema): ?string
    {
        $property = is_array($schema['discriminator'] ?? null) ? ($schema['discriminator']['propertyName'] ?? null) : null;

        return is_string($property) && 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $property) && 'this' !== $property ? $property : null;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return list<string>|null the variants, `null` where one of the members is no component object
     */
    private function components(array $schema): ?array
    {
        $members = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        if (!is_array($members) || count($members) < 2) {
            return null;
        }
        $components = [];
        foreach ($members as $member) {
            $component = is_array($member) && is_string($member['$ref'] ?? null) ? self::last($member['$ref']) : null;
            if (null === $component || !$this->isObject($component)) {
                return null;
            }
            $components[] = $component;
        }

        return array_values(array_unique($components));
    }

    /**
     * @param array<mixed> $discriminator
     * @param list<string> $components
     *
     * @return array<string, string>
     */
    private function values(array $discriminator, array $components): array
    {
        $variants = [];
        foreach (is_array($discriminator['mapping'] ?? null) ? $discriminator['mapping'] : [] as $value => $target) {
            $component = is_string($target) ? self::last($target) : null;
            if (in_array($component, $components, true) && !array_key_exists((string) $value, $variants)) {
                $variants[(string) $value] = $component;
            }
        }
        $named = array_values($variants);
        foreach (array_diff($components, $named, array_keys($variants)) as $component) {
            $variants[$component] = $component;
        }

        return $variants;
    }

    private function isObject(string $component): bool
    {
        $schema = $this->schemas[$component] ?? null;
        if (!is_array($schema)) {
            return false;
        }
        $flat = null === SchemaComposition::reference($schema) ? (new SchemaComposition($this->schemas))->flatten($schema) : $schema;

        return !AliasSchema::is($flat) && 'string' !== SchemaType::of($flat)->name;
    }
}
