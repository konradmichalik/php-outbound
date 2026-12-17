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

namespace KonradMichalik\Outbound\Attribute;

use Attribute;

/**
 * Discriminator.
 *
 * Tells the response mapper which class to build for an interface or abstract class, from the data of the response.
 * The resolver is a static method that takes the keys it needs as parameters and returns a class name; its return
 * type names the possible classes, as in `@return class-string<Cat>|class-string<Dog>`.
 * `outbound:spec:generate` writes it for a `oneOf` with a `discriminator`.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class Discriminator
{
    /**
     * @param class-string                $class    the interface or abstract class that is mapped
     * @param array{class-string, string} $resolver the static method that returns the class for the data
     */
    public function __construct(
        public string $class,
        public array $resolver,
    ) {}
}
