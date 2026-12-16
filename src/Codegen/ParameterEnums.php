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

use KonradMichalik\Outbound\Spec\{SpecOperation, SpecParameter};

use function array_key_exists;
use function array_unique;
use function in_array;
use function is_array;
use function json_encode;
use function sort;
use function strtoupper;

/**
 * ParameterEnums.
 *
 * Names the enums declared inline on parameters. One named after its parameter (`Detail`) reads better than one named after the operation too, and operations that declare the same enum share it. Where one name stands for different values, or another type already has the name, the operation stays in the name.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ParameterEnums
{
    /** @var array<string, string|false> parameter class name => the values it stands for, or false when they differ */
    private array $values = [];

    /** @var array<string, list<string>> parameter class name => the operations that declare an enum of that name, as `GET /path` */
    private array $operations = [];

    /**
     * @param list<SpecOperation> $operations
     * @param list<string>        $taken      names of the classes that exist already
     */
    public function __construct(array $operations, private readonly array $taken)
    {
        foreach ($operations as $operation) {
            foreach ($operation->parameters as $parameter) {
                $values = self::values($parameter->schema);
                if (null === $values) {
                    continue;
                }
                $name = Names::className($parameter->name);
                $this->operations[$name][] = strtoupper($operation->method).' '.$operation->path;
                $this->values[$name] = !array_key_exists($name, $this->values) || $this->values[$name] === $values ? $values : false;
            }
        }
    }

    /**
     * The name the types of a parameter start with, `$operation` being the studly name of its operation.
     */
    public function context(string $operation, SpecParameter $parameter): string
    {
        return $this->isShared($parameter) ? Names::className($parameter->name) : $operation.Names::studly($parameter->name);
    }

    /**
     * The operations that declare the enum of a parameter, as `GET /path`: all that share it, or just the one.
     *
     * @return list<string>
     */
    public function declaredBy(SpecOperation $operation, SpecParameter $parameter): array
    {
        if (!$this->isShared($parameter)) {
            return [strtoupper($operation->method).' '.$operation->path];
        }
        $operations = array_unique($this->operations[Names::className($parameter->name)]);
        sort($operations);

        return $operations;
    }

    /**
     * @param array<mixed> $schema
     */
    public static function isList(array $schema): bool
    {
        return null !== self::values($schema) && 'array' === SchemaType::of($schema)->name;
    }

    /**
     * The key of the one member of a oneOf or anyOf that is an inline enum. A union of two enums has none, its members stay told apart by number.
     *
     * @param array<mixed> $members
     */
    public static function enumMember(array $members): int|string|null
    {
        $found = null;
        foreach ($members as $index => $member) {
            if (!is_array($member) || !self::isEnum($member)) {
                continue;
            }
            if (null !== $found) {
                return null;
            }
            $found = $index;
        }

        return $found;
    }

    private function isShared(SpecParameter $parameter): bool
    {
        $name = Names::className($parameter->name);

        return null !== self::values($parameter->schema) && false !== $this->values[$name] && !in_array($name, $this->taken, true);
    }

    /**
     * @param array<mixed> $schema
     */
    private static function values(array $schema): ?string
    {
        if ('array' === SchemaType::of($schema)->name) {
            $schema = (array) ($schema['items'] ?? []);
        }
        $members = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        if (is_array($members)) {
            // The other members are named after the same context, so they have to be the same too to be shared.
            return null === self::enumMember($members) ? null : json_encode($members, \JSON_THROW_ON_ERROR);
        }

        return self::isEnum($schema) ? json_encode($schema['enum'], \JSON_THROW_ON_ERROR) : null;
    }

    /**
     * @param array<mixed> $schema
     */
    private static function isEnum(array $schema): bool
    {
        return 'string' === SchemaType::of($schema)->name && is_array($schema['enum'] ?? null);
    }
}
