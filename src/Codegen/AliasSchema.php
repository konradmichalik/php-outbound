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

use function in_array;
use function is_array;
use function is_string;

/**
 * AliasSchema.
 *
 * A component schema that is a number, a boolean, a string without enum, a list, a map, a reference to another schema
 * or a oneOf or anyOf is no object (a type list such as `[string, "null"]` counts by its one type besides null, one of
 * several types or none is no object either, a missing `type` is read from what the schema declares): it gets no class,
 * the type it stands for is used where it is referenced.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AliasSchema
{
    /**
     * @param array<mixed> $schema
     */
    public static function is(array $schema): bool
    {
        $type = SchemaType::of($schema)->name;

        return is_string($schema['$ref'] ?? null)
            || isset($schema['oneOf']) || isset($schema['anyOf'])
            || null !== SchemaComposition::reference($schema)
            || (null === $type && !isset($schema['allOf']))
            || 'array' === $type
            || ('object' === $type && !isset($schema['properties']) && (is_array($schema['additionalProperties'] ?? null) || true === ($schema['additionalProperties'] ?? null)))
            || in_array($type, ['integer', 'number', 'boolean'], true)
            || ('string' === $type && !is_array($schema['enum'] ?? null));
    }
}
