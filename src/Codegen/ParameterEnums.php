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
use function in_array;
use function is_array;
use function json_encode;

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
                $this->values[$name] = !array_key_exists($name, $this->values) || $this->values[$name] === $values ? $values : false;
            }
        }
    }

    /**
     * The name the types of a parameter start with, `$operation` being the studly name of its operation.
     */
    public function context(string $operation, SpecParameter $parameter): string
    {
        $name = Names::className($parameter->name);
        $shared = null !== self::values($parameter->schema) && false !== $this->values[$name] && !in_array($name, $this->taken, true);

        return $shared ? $name : $operation.Names::studly($parameter->name);
    }

    /**
     * @param array<mixed> $schema
     */
    public static function isList(array $schema): bool
    {
        return null !== self::values($schema) && 'array' === SchemaType::of($schema)->name;
    }

    /**
     * @param array<mixed> $schema
     */
    private static function values(array $schema): ?string
    {
        if ('array' === SchemaType::of($schema)->name) {
            $schema = (array) ($schema['items'] ?? []);
        }

        return 'string' === SchemaType::of($schema)->name && is_array($schema['enum'] ?? null) ? json_encode($schema['enum'], \JSON_THROW_ON_ERROR) : null;
    }
}
