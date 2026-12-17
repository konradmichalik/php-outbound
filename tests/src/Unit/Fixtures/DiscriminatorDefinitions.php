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

namespace KonradMichalik\Outbound\Tests\Unit\Fixtures\Discriminator;

use InvalidArgumentException;
use KonradMichalik\Outbound\Attribute\{Connection, Discriminator, Get};

use function sprintf;

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
interface Pet {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Cat implements Pet
{
    public function __construct(
        public string $name,
        public bool $indoor,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Dog implements Pet
{
    public function __construct(
        public string $name,
        public int $barks,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PetResolver
{
    /**
     * @return class-string<Cat>|class-string<Dog>
     */
    public static function resolve(string $petType): string
    {
        return match ($petType) {
            'cat' => Cat::class,
            'dog' => Dog::class,
            default => throw new InvalidArgumentException(sprintf('Unknown pet type "%s".', $petType)),
        };
    }
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class TwinResolver
{
    /**
     * @return class-string<Cat>|class-string<Cat>
     */
    public static function resolve(string $petType): string
    {
        return Cat::class;
    }
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
interface Toy {}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Ball implements Toy
{
    public function __construct(
        public int $size,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ToyResolver
{
    /**
     * @return class-string<Ball>
     */
    public static function resolve(string $toyType): string
    {
        return Ball::class;
    }
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class Owner
{
    public function __construct(
        public Pet $pet,
        public Toy $toy,
    ) {}
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://discriminator.example.com')]
interface DiscriminatorApi
{
    #[Get('/pet')]
    #[Discriminator(Pet::class, [PetResolver::class, 'resolve'])]
    public function pet(): Pet;

    /**
     * @return list<Pet>
     */
    #[Get('/pets')]
    #[Discriminator(Pet::class, [PetResolver::class, 'resolve'])]
    public function pets(): array;

    #[Get('/owner')]
    #[Discriminator(Pet::class, [PetResolver::class, 'resolve'])]
    #[Discriminator(Toy::class, [ToyResolver::class, 'resolve'])]
    public function owner(): Owner;

    #[Get('/bare')]
    public function bare(): Pet;
}

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Connection(baseUri: 'https://discriminator.example.com')]
interface BrokenDiscriminatorApi
{
    #[Get('/pet')]
    #[Discriminator(Pet::class, [PetResolver::class, 'missing'])]
    public function pet(): Pet;
}
