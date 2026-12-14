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

namespace KonradMichalik\Outbound\Contract;

use KonradMichalik\Outbound\Attribute\SpecIgnore;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

use function array_keys;
use function array_map;

/**
 * IgnoreReader.
 *
 * Reads the #[SpecIgnore] attributes of the client into rules.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class IgnoreReader
{
    /**
     * @param ReflectionClass<object>|ReflectionMethod|ReflectionProperty $target
     * @param class-string                                                $class
     *
     * @return list<IgnoreRule>
     */
    public static function read(ReflectionClass|ReflectionMethod|ReflectionProperty $target, string $class, ?string $member, bool $spec = false): array
    {
        $file = $target instanceof ReflectionProperty ? $target->getDeclaringClass()->getFileName() : $target->getFileName();
        $line = $target instanceof ReflectionProperty ? null : $target->getStartLine();

        return array_map(static function (ReflectionAttribute $attribute) use ($class, $member, $file, $line, $spec): IgnoreRule {
            $ignore = $attribute->newInstance();

            return new IgnoreRule($class, $member, $ignore->only, $ignore->reason, $file ?: null, $line ?: null, $spec);
        }, $target->getAttributes(SpecIgnore::class));
    }

    /**
     * @param array<class-string, ContractObject> $objects
     * @param array<class-string, ContractEnum>   $enums
     *
     * @return list<IgnoreRule>
     */
    public static function ofTypes(array $objects, array $enums): array
    {
        $rules = [];
        foreach ([...array_keys($objects), ...array_keys($enums)] as $class) {
            $reflection = new ReflectionClass($class);
            $rules = [...$rules, ...self::read($reflection, $class, null)];
            foreach ($objects[$class]->properties ?? [] as $property) {
                if ($reflection->hasProperty($property->name)) {
                    $rules = [...$rules, ...self::read($reflection->getProperty($property->name), $class, '$'.$property->name)];
                }
            }
        }

        return $rules;
    }
}
