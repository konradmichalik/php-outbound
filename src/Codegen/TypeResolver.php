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
use KonradMichalik\Outbound\Spec\{SpecContract, SpecOperation, SpecParameter, SpecResponse};
use KonradMichalik\Outbound\Value\Date;

use function array_filter;
use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function ltrim;
use function preg_match;
use function sprintf;
use function strrpos;
use function strtolower;
use function strval;
use function substr;

/**
 * TypeResolver.
 *
 * Turns the schemas of a spec into PHP types, one run of the generator at a time. It writes the DTOs and enums that
 * the types need, and remembers where in the spec the type being resolved is declared and whether a type holds `mixed`.
 * `components()` has to run before the types of operations are resolved.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TypeResolver
{
    /** The PHP type of a string by its `format`: a day only is sent without time. */
    private const array DATE_TYPES = ['date' => '\\'.Date::class, 'date-time' => '\\DateTimeImmutable'];

    /** @var list<string> the aliases being resolved, a reference that leads back to one of them ends the chain */
    private array $aliases = [];

    /** @var bool whether a generated type holds `mixed`, which the mapper only accepts with `allowMixed` */
    private bool $allowMixed = false;

    private ParameterEnums $parameterEnums;

    /** @var list<string> the class names of the components in lower case, which an inline type never takes */
    private array $reserved = [];

    /** @var array<string, string> the context by the class name in lower case that an inline type took */
    private array $inline = [];

    /** @var string where in the spec the type being generated is declared, `` for a component */
    private string $origin = '';

    /** @var list<string> the property names that lead from there to the type being generated */
    private array $originPath = [];

    /** @var ?Direction which way the type being resolved travels, null where it does not matter */
    private ?Direction $direction = null;

    private SchemaDirections $directions;

    /** @var array<string, list<string>> the interfaces for requests that a class implements by class name */
    private array $inputImplements = [];

    /**
     * @param array<string, array{property: string, variants: array<string, string>}> $unions     the discriminated unions by component name
     * @param array<string, list<string>>                                             $implements the interfaces a variant implements by component name
     */
    public function __construct(
        private readonly SpecContract $contract,
        private readonly string $namespace,
        private readonly GeneratedFiles $files,
        private readonly array $unions,
        private readonly array $implements,
    ) {}

    /**
     * Generates the DTOs and enums of the components. Types declared inline follow while the operations are written.
     */
    public function components(): void
    {
        $this->reserved = $this->componentClasses();
        $this->inline = [];
        $this->directions = new SchemaDirections($this->contract, $this->isAlias(...), $this->unions);
        $this->reserved = [...$this->reserved, ...$this->directions->nameInputs($this->reserved)];
        foreach ($this->directions->unionInterfaces() as $interface) {
            $this->files->put('Dto/'.$interface.'.php', ClassFile::contract($this->namespace.'\\Dto', $interface));
        }
        $this->inputImplements = $this->directions->requestInterfaces();
        foreach ($this->contract->schemas as $name => $schema) {
            if (!isset($this->unions[$name]) && !$this->isAlias($schema)) {
                $this->component((string) $name, $schema);
            }
        }
        $this->parameterEnums = new ParameterEnums($this->contract->operations, array_map(static fn (string $path): string => substr($path, 4, -4), $this->files->paths()));
    }

    /**
     * The type of a request body, which leaves out what only a response holds.
     *
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    public function requestType(array $schema, string $context, array &$uses): array
    {
        $outer = $this->direction;
        $this->direction = Direction::Request;
        $type = $this->phpType($schema, $context, $uses);
        $this->direction = $outer;

        return $type;
    }

    /**
     * Whether a type the mapper fills holds `mixed`, so the connection has to allow it.
     */
    public function allowsMixed(): bool
    {
        return $this->allowMixed;
    }

    public static function referenceName(string $reference): string
    {
        return substr($reference, (int) strrpos($reference, '/') + 1);
    }

    /**
     * Whether a schema, after following its references, is `format: password`.
     *
     * @param array<array-key, mixed> $schema
     */
    public function isPassword(array $schema): bool
    {
        for ($depth = 0; $depth < 10 && is_string($schema['$ref'] ?? null); ++$depth) {
            $schema = $this->contract->schemas[self::referenceName($schema['$ref'])] ?? [];
        }

        return 'password' === ($schema['format'] ?? null);
    }

    public function declaredAt(string $origin): void
    {
        $this->origin = $origin;
        $this->originPath = [];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    public function phpType(array $schema, string $context, array &$uses): array
    {
        if (is_array($schema['allOf'] ?? null) && null === SchemaComposition::reference($schema)) {
            $schema = $this->composition()->flatten($schema);
        }
        $type = SchemaType::of($schema);
        [$php, $doc] = $this->baseType($schema, $type->name, $context, $uses);

        return [$type->nullableType($php), $doc];
    }

    /**
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string}
     */
    public function returnType(?SpecResponse $response, string $context, array &$uses): array
    {
        if (null === $response) {
            return ['void', null];
        }
        $schema = $response->jsonSchema;
        if (null !== $schema) {
            $outer = $this->direction;
            $this->direction = Direction::Response;
            $type = $this->mapped($this->phpType($schema, $context.'Result', $uses));
            $this->direction = $outer;

            return $type;
        }

        return $response->hasContent ? ['string', null] : ['void', null];
    }

    /**
     * The class an error response with an object schema is mapped onto, null for anything else.
     *
     * @param list<string> $uses
     */
    public function errorType(SpecResponse $response, string $context, array &$uses): ?string
    {
        $schema = $response->jsonSchema;
        if (null === $schema) {
            return null;
        }
        if (is_array($schema['allOf'] ?? null) && null === SchemaComposition::reference($schema)) {
            $schema = $this->composition()->flatten($schema);
        }
        $reference = is_string($schema['$ref'] ?? null) ? $schema['$ref'] : SchemaComposition::reference($schema);
        if (null !== $reference) {
            $name = self::referenceName($reference);
            $target = $this->contract->schemas[$name] ?? null;
            if (!is_array($target) || isset($this->unions[$name]) || $this->isAlias($target)) {
                return null;
            }
            $schema = $this->composition()->flatten($target);
        }
        if (!is_array($schema['properties'] ?? null)) {
            return null;
        }

        return ltrim($this->phpType($response->jsonSchema, $context, $uses)[0], '?');
    }

    /**
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    public function parameterType(SpecOperation $operation, SpecParameter $parameter, string $name, array &$uses): array
    {
        $context = $this->parameterEnums->context($name, $parameter);
        $this->declaredAt(implode(', ', array_map(static fn (string $declaring): string => '`'.$declaring.'`', $this->parameterEnums->declaredBy($operation, $parameter))).', parameter `'.$parameter->name.'`');
        $schema = $parameter->schema;
        if (!ParameterEnums::isList($schema)) {
            return $this->requestType($schema, $context, $uses);
        }
        // A list of enum values needs no name of its own, the enum is the item.
        [$item, $itemDoc] = $this->requestType((array) $schema['items'], $context, $uses);

        return [SchemaType::of($schema)->nullableType('array'), sprintf('list<%s>', $itemDoc ?? $item)];
    }

    /**
     * The DTO of a component. One that travels both ways and has properties of one direction only has a second one for requests.
     *
     * @param array<mixed> $schema
     */
    private function component(string $name, array $schema): void
    {
        $class = Names::className($name);
        $this->direction = $this->directions->onlyDirection($name);
        if ($this->directions->isSplit($name)) {
            $this->direction = Direction::Response;
            $this->schema($class, $schema);
            $this->direction = Direction::Request;
            $this->declaredAt('schema `'.$class.'`');
            $this->schema($this->directions->classFor($name, Direction::Request), $schema, 'schema `'.$class.'`, sent in requests without its read-only properties');
        } else {
            $this->schema($class, $schema);
        }
        $this->direction = null;
    }

    /**
     * A type the mapper fills. The mapper accepts `mixed` only with `allowMixed`, so the connection is marked.
     *
     * @param array{0: string, 1: ?string} $type PHP type and PHPDoc type
     *
     * @return array{0: string, 1: ?string}
     */
    private function mapped(array $type): array
    {
        $this->allowMixed = $this->allowMixed || 1 === preg_match('/\\bmixed\\b/', $type[1] ?? $type[0]);

        return $type;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string> the scalar enum values, a spec may hold anything
     */
    private static function enumCases(array $values): array
    {
        return array_values(array_unique(array_map(strval(...), array_filter($values, is_scalar(...)))));
    }

    /**
     * @param array<mixed> $schema
     */
    private static function description(array $schema): ?string
    {
        return is_string($schema['description'] ?? null) ? $schema['description'] : null;
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function objectType(array $schema, string $context, array &$uses): array
    {
        $additional = $schema['additionalProperties'] ?? null;
        if (is_array($additional) || (true === $additional && !isset($schema['properties']))) {
            [$value, $valueDoc] = $this->phpType(true === $additional ? [] : $additional, $context.'Value', $uses);

            return ['array', sprintf('array<string, %s>', $valueDoc ?? $value)];
        }
        if (is_array($schema['properties'] ?? null)) {
            $class = $this->inlineName($context);
            $this->schema($class, $schema, $this->origin());
            $uses[] = $this->namespace.'\\Dto\\'.$class;

            return [$class, null];
        }

        return ['array', 'array<string, mixed>'];
    }

    /**
     * The class names that the components of the spec generate: a type alias has none.
     *
     * @return list<string>
     */
    private function componentClasses(): array
    {
        $classes = [];
        foreach ($this->contract->schemas as $name => $schema) {
            if (isset($this->unions[$name]) || !$this->isAlias($schema)) {
                $classes[] = strtolower(Names::className((string) $name));
            }
        }

        return $classes;
    }

    /**
     * The name for a type declared inline: its context, numbered where a component or another inline type has the name. PHP does not tell class names apart by case.
     */
    private function inlineName(string $context): string
    {
        for ($number = 1;; ++$number) {
            $name = 1 === $number ? $context : $context.$number;
            $key = strtolower($name);
            if (!in_array($key, $this->reserved, true) && ($this->inline[$key] ?? $context) === $context) {
                $this->inline[$key] = $context;

                return $name;
            }
        }
    }

    /**
     * @param array<mixed> $schema
     */
    private function isAlias(array $schema): bool
    {
        return AliasSchema::is(null === SchemaComposition::reference($schema) ? $this->composition()->flatten($schema) : $schema);
    }

    private function composition(): SchemaComposition
    {
        return new SchemaComposition($this->contract->schemas);
    }

    /**
     * The members of a oneOf or anyOf as one union. `null` as a member makes it nullable, and a type that all members share is that type alone.
     *
     * @param array<mixed> $members
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function unionType(array $members, string $context, array &$uses): array
    {
        $variants = [];
        $nullable = false;
        $enum = ParameterEnums::enumMember($members);
        foreach (array_values($members) as $index => $member) {
            if (!is_array($member)) {
                continue;
            }
            if ('null' === ($member['type'] ?? null)) {
                $nullable = true;

                continue;
            }
            $variants[] = $this->phpType($member, $index === $enum ? $context : $context.'Variant'.($index + 1), $uses);
        }

        return PhpType::union($variants, $nullable);
    }

    /**
     * A component that is a number, a string or a list is no class: the type it stands for is used instead.
     *
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function referencedType(string $reference, string $context, array &$uses): array
    {
        $name = self::referenceName($reference);
        $target = $this->contract->schemas[$name] ?? null;
        if (null !== $target && !isset($this->unions[$name]) && $this->isAlias($target)) {
            if (in_array($name, $this->aliases, true)) {
                return ['mixed', null];
            }
            $this->aliases[] = $name;
            // The alias is declared in the components, wherever the operation or property that refers to it is.
            [$outerOrigin, $outerPath] = [$this->origin, $this->originPath];
            $this->declaredAt('schema `'.$name.'`');
            $type = $this->phpType($target, $this->directions->aliasContext($name, $this->direction), $uses);
            [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];
            array_pop($this->aliases);

            return $type;
        }
        $class = $this->directions->classFor($name, $this->direction);
        $uses[] = $this->namespace.'\\Dto\\'.$class;

        return [$class, null];
    }

    /**
     * @param array<mixed> $schema
     * @param list<string> $uses
     *
     * @return array{0: string, 1: ?string} PHP type and PHPDoc type
     */
    private function baseType(array $schema, ?string $type, string $context, array &$uses): array
    {
        if (is_string($schema['$ref'] ?? null)) {
            return $this->referencedType($schema['$ref'], $context, $uses);
        }
        $reference = SchemaComposition::reference($schema);
        if (null !== $reference) {
            return $this->referencedType($reference, $context, $uses);
        }
        $variants = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        if (is_array($variants)) {
            return $this->unionType($variants, $context, $uses);
        }
        if ('array' === $type) {
            [$item, $itemDoc] = $this->phpType((array) ($schema['items'] ?? []), $context.'Item', $uses);

            return ['array', sprintf('list<%s>', $itemDoc ?? $item)];
        }
        if ('object' === $type) {
            return $this->objectType($schema, $context, $uses);
        }
        if ('string' === $type && is_array($schema['enum'] ?? null)) {
            $class = $this->inlineName($context);
            $this->files->put('Dto/'.$class.'.php', ClassFile::enum($this->namespace.'\\Dto', $class, self::enumCases($schema['enum']), self::description($schema), $this->origin()));
            $uses[] = $this->namespace.'\\Dto\\'.$class;

            return [$class, null];
        }

        return [match (true) {
            'integer' === $type => 'int',
            'number' === $type => 'float',
            'boolean' === $type => 'bool',
            'string' === $type && in_array($schema['format'] ?? null, ['date-time', 'date'], true) => self::DATE_TYPES[$schema['format']],
            null === $type && !isset($schema['type']) => 'mixed',
            default => 'string',
        }, null];
    }

    /**
     * Where in the spec the type being generated is declared, null for a component.
     */
    private function origin(): ?string
    {
        if ('' === $this->origin) {
            return null;
        }

        return [] === $this->originPath ? $this->origin : $this->origin.', property `'.implode('.', $this->originPath).'`';
    }

    /**
     * @param array<mixed> $schema
     */
    private function schema(string $class, array $schema, ?string $origin = null): void
    {
        $schema = $this->composition()->flatten($schema);
        [$outerOrigin, $outerPath] = [$this->origin, $this->originPath];
        if (null === $origin) {
            $this->declaredAt('schema `'.$class.'`');
        }
        if ('string' === SchemaType::of($schema)->name && is_array($schema['enum'] ?? null)) {
            $this->files->put('Dto/'.$class.'.php', ClassFile::enum($this->namespace.'\\Dto', $class, self::enumCases($schema['enum']), self::description($schema), $origin));
            [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];

            return;
        }
        $required = (array) ($schema['required'] ?? []);
        $properties = [];
        $uses = [];
        $names = PropertyNames::of($schema);
        foreach ((array) ($schema['properties'] ?? []) as $name => $property) {
            if (!is_array($property) || $this->directions->leavesOut($property, $this->direction)) {
                continue;
            }
            $this->originPath[] = (string) $name;
            [$type, $doc] = $this->mapped($this->phpType($property, $class.Names::studly((string) $name), $uses));
            array_pop($this->originPath);
            $properties[] = ['name' => $names[(string) $name], 'type' => $type, 'doc' => $doc, 'optional' => !in_array($name, $required, true), 'description' => self::description($property), 'sensitive' => $this->isPassword($property)];
        }
        $this->files->put('Dto/'.$class.'.php', ClassFile::dto($this->namespace.'\\Dto', $class, $properties, self::description($schema), implements: [...($this->implements[$class] ?? []), ...($this->inputImplements[$class] ?? [])], origin: $origin));
        [$this->origin, $this->originPath] = [$outerOrigin, $outerPath];
    }
}
