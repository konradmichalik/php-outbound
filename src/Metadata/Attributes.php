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

namespace KonradMichalik\Outbound\Metadata;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use Reflector;

/**
 * Attributes.
 *
 * Reads the first attribute of a class, method or parameter, including subclasses of the requested one.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class Attributes
{
    /**
     * @template T of object
     *
     * @param ReflectionClass<object>|ReflectionMethod|ReflectionParameter $reflector
     * @param class-string<T>                                              $attribute
     *
     * @return T|null
     */
    public static function first(Reflector $reflector, string $attribute): ?object
    {
        $attributes = $reflector->getAttributes($attribute, ReflectionAttribute::IS_INSTANCEOF);

        return isset($attributes[0]) ? $attributes[0]->newInstance() : null;
    }
}
