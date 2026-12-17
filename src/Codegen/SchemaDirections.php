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

use KonradMichalik\Outbound\Contract\Direction;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation};

use function array_filter;
use function array_intersect;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function strtolower;

/**
 * SchemaDirections.
 *
 * Tells which way the components of a spec travel: a schema reached from a request body or a parameter is sent, one
 * reached from a success response is received, found transitively through `$ref`, `allOf`, lists and properties.
 * A schema that carries `readOnly` or `writeOnly` properties, directly or in a schema it refers to, and that travels
 * both ways, is split: the DTO keeps the response shape and a second one is the request shape. Any other schema keeps
 * one DTO, which leaves out the properties of the direction it does not travel. A base that `allOf` only merges is no
 * type that is sent or received, so it is not split.
 *
 * A discriminated union is no class, it passes on what its variants carry. The variants are split like any other
 * schema, and a union with a split variant has an interface for requests that the request classes implement.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SchemaDirections
{
    /** @var array<string, true> */
    private array $sent = [];

    /** @var array<string, true> */
    private array $received = [];

    /** @var array<string, true> the components that carry a flag, in themselves or through a component they refer to */
    private array $carrying = [];

    /** @var list<string> the components that need a request variant */
    private array $split = [];

    /** @var array<string, list<string>> the variants of the discriminated unions that have one among the split components, by component name */
    private array $splitUnions = [];

    /** @var array<string, string> the class for requests by component name */
    private array $inputs = [];

    private readonly SchemaReferences $references;

    /**
     * @param callable(array<mixed>): bool                                            $isAlias for a component whether it stands for another type and has no class
     * @param array<string, array{property: string, variants: array<string, string>}> $unions  the discriminated unions by component name
     */
    public function __construct(private readonly SpecContract $contract, callable $isAlias, array $unions)
    {
        $classes = [];
        $aliases = [];
        foreach ($contract->schemas as $key => $schema) {
            $name = (string) $key;
            if (isset($unions[$name]) || $isAlias($schema)) {
                $aliases[] = $name;
            } else {
                $classes[] = $name;
            }
        }
        $this->references = new SchemaReferences($contract->schemas);
        $this->sent = $this->references->used($this->roots(Direction::Request));
        $this->received = $this->references->used($this->roots(Direction::Response));
        $this->carrying = $this->carrying($classes, $aliases);
        $this->split = $this->splitComponents($classes);
        foreach ($unions as $name => $union) {
            if ([] !== array_intersect($union['variants'], $this->split)) {
                $this->splitUnions[$name] = array_values(array_unique($union['variants']));
            }
        }
    }

    /**
     * Names the class for requests of every split component and the interface for requests of every split union: `<Name>Input`, numbered where another class has the name.
     *
     * @param list<string> $reserved the class names in use, in lower case
     *
     * @return list<string> the names given, in lower case
     */
    public function nameInputs(array $reserved): array
    {
        $given = [];
        foreach ([...$this->split, ...array_keys($this->splitUnions)] as $name) {
            $class = Names::className($name).'Input';
            for ($number = 2; in_array(strtolower($class), $reserved, true); ++$number) {
                $class = Names::className($name).'Input'.$number;
            }
            $reserved[] = $given[] = strtolower($class);
            $this->inputs[$name] = $class;
        }

        return $given;
    }

    /**
     * The name that types declared inline in an alias take. A request gets its own where the alias carries a flag, so the two do not write the same class.
     */
    public function aliasContext(string $name, ?Direction $direction): string
    {
        return Names::className($name).(Direction::Request === $direction && isset($this->carrying[$name]) ? 'Input' : '');
    }

    /**
     * The interfaces for requests of the split unions, which `nameInputs()` has named.
     *
     * @return list<string>
     */
    public function unionInterfaces(): array
    {
        return array_map(fn (string $name): string => $this->inputs[$name], array_keys($this->splitUnions));
    }

    /**
     * The interfaces for requests that a class implements, by the name of the class: every variant of a split union implements it, in the form that is sent.
     *
     * @return array<string, list<string>>
     */
    public function requestInterfaces(): array
    {
        $interfaces = [];
        foreach ($this->splitUnions as $name => $variants) {
            foreach ($variants as $variant) {
                $interfaces[$this->classFor($variant, Direction::Request)][] = $this->inputs[$name];
            }
        }

        return $interfaces;
    }

    /**
     * The class of a component: the one for requests if it has one and the direction is a request.
     */
    public function classFor(string $name, ?Direction $direction): string
    {
        return Direction::Request === $direction ? ($this->inputs[$name] ?? Names::className($name)) : Names::className($name);
    }

    /**
     * Whether the component has a DTO of its own for requests, or the union an interface of its own.
     */
    public function isSplit(string $name): bool
    {
        return in_array($name, $this->split, true) || isset($this->splitUnions[$name]);
    }

    /**
     * The direction a component's only DTO is generated for, null when it travels both ways or none, which keeps all its properties.
     */
    public function onlyDirection(string $name): ?Direction
    {
        return match (true) {
            isset($this->sent[$name]) && !isset($this->received[$name]) => Direction::Request,
            isset($this->received[$name]) && !isset($this->sent[$name]) => Direction::Response,
            default => null,
        };
    }

    /**
     * Whether a property is left out of the DTO of this direction.
     *
     * @param array<mixed> $property
     */
    public function leavesOut(array $property, ?Direction $direction): bool
    {
        if (null === $direction) {
            return false;
        }
        $flag = Direction::Request === $direction ? 'readOnly' : 'writeOnly';

        return true === ($property[$flag] ?? false) || true === ($this->referenced($property)[$flag] ?? false);
    }

    /**
     * @param array<mixed> $property
     *
     * @return array<mixed>
     */
    private function referenced(array $property): array
    {
        $reference = $property['$ref'] ?? SchemaComposition::reference($property);

        return is_string($reference) ? ($this->contract->schemas[TypeResolver::referenceName($reference)] ?? []) : [];
    }

    /**
     * @param list<string> $classes
     *
     * @return list<string> the classes that are sent and received as a type, and carry a flag
     */
    private function splitComponents(array $classes): array
    {
        return array_values(array_filter($classes, fn (string $name): bool => isset($this->carrying[$name], $this->sent[$name], $this->received[$name])));
    }

    /**
     * @return list<array<mixed>>
     */
    private function roots(Direction $direction): array
    {
        $roots = [];
        foreach ($this->contract->operations as $operation) {
            $roots = [...$roots, ...self::operationRoots($operation, $direction)];
        }

        return $roots;
    }

    /**
     * @return list<array<mixed>>
     */
    private static function operationRoots(SpecOperation $operation, Direction $direction): array
    {
        if (Direction::Response === $direction) {
            return null === $operation->successResponse?->jsonSchema ? [] : [$operation->successResponse->jsonSchema];
        }
        $roots = [];
        foreach ($operation->parameters as $parameter) {
            $roots[] = $parameter->schema;
        }

        return [...$roots, ...array_values($operation->requestBody->schemas ?? [])];
    }

    /**
     * The components that carry a `readOnly` or `writeOnly` property, in their own schema or through a component they refer to.
     * A component that is no class of its own passes on what it refers to.
     *
     * @param list<string> $classes
     * @param list<string> $aliases
     *
     * @return array<string, true>
     */
    private function carrying(array $classes, array $aliases): array
    {
        $scans = [];
        foreach ([...$classes, ...$aliases] as $name) {
            $scans[] = [$name, $this->references->of($this->contract->schemas[$name] ?? [])];
        }
        $carrying = [];
        do {
            $known = count($carrying);
            foreach ($scans as [$name, $scan]) {
                if (!isset($carrying[$name]) && ($scan[0] || [] !== array_filter($scan[1], static fn (string $child): bool => isset($carrying[$child])))) {
                    $carrying[$name] = true;
                }
            }
        } while (count($carrying) > $known);

        return $carrying;
    }
}
