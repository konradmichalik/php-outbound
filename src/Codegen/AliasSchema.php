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
 * A component schema that is a number, a string, a list, a reference to another schema or a oneOf or anyOf is no object
 * (a type list such as `[string, "null"]` counts by its one type besides null, one of several types is no object either):
 * it gets no class, the type it stands for is used where it is referenced.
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
        $type = isset($schema['type']) ? SchemaType::of($schema)->name : null;

        return is_string($schema['$ref'] ?? null)
            || isset($schema['oneOf']) || isset($schema['anyOf'])
            || null !== SchemaComposition::reference($schema)
            || (isset($schema['type']) && null === $type)
            || 'array' === $type
            || (in_array($type, ['string', 'integer', 'number', 'boolean'], true) && !is_array($schema['enum'] ?? null));
    }
}
