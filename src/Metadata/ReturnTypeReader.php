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

use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Value\{Deferred, RawResponse};
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;

use function array_map;
use function count;
use function implode;
use function in_array;
use function ltrim;
use function preg_match;
use function sprintf;
use function str_ends_with;
use function str_split;
use function strlen;
use function substr;
use function trim;

/**
 * ReturnTypeReader.
 *
 * Turns the native return type and the PHPDoc of an endpoint method into a
 * ReturnType, keeping generics such as `Deferred<UserDto>` intact.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class ReturnTypeReader
{
    public function __construct(
        private TypeResolver $types = new TypeResolver(),
    ) {}

    /**
     * @param ReflectionClass<object> $interface
     */
    public function read(ReflectionClass $interface, ReflectionMethod $method, string $key): ReturnType
    {
        $type = $method->getReturnType();
        if (null === $type) {
            throw new InvalidDefinition(sprintf('%s needs a return type.', $key), 1794700021);
        }
        if ($type instanceof ReflectionNamedType && 'never' === $type->getName()) {
            throw new InvalidDefinition(sprintf('%s: an endpoint returns, so never is no valid return type.', $key), 1794700039);
        }
        $doc = self::docType((string) $method->getDocComment(), 'return');
        $resolvedDoc = null !== $doc ? $this->types->resolve($doc, $interface) : null;

        if ($type instanceof ReflectionUnionType) {
            $names = array_map(static fn (ReflectionNamedType|ReflectionIntersectionType $t): string => (string) $t, $type->getTypes());

            return new ReturnType(ReturnKind::Mapped, $resolvedDoc ?? implode('|', $names), $type->allowsNull());
        }
        if (!$type instanceof ReflectionNamedType) {
            throw new InvalidDefinition(sprintf('%s: intersection return types are not supported.', $key), 1794700022);
        }

        $name = $type->getName();
        $nullable = $type->allowsNull() && 'mixed' !== $name && 'null' !== $name;

        return match (true) {
            'void' === $name => new ReturnType(ReturnKind::Void, 'void'),
            RawResponse::class === $name => new ReturnType(ReturnKind::Raw, RawResponse::class),
            Deferred::class === $name => new ReturnType(ReturnKind::Deferred, self::genericArgument($resolvedDoc, $key, 'Deferred<T>')),
            in_array($name, ['iterable', 'Generator', 'Traversable', 'Iterator'], true) => new ReturnType(ReturnKind::Iterable, self::genericArgument($resolvedDoc, $key, 'iterable<T>', 'Generator' === $name)),
            'array' === $name => new ReturnType(ReturnKind::Mapped, $resolvedDoc ?? 'array', $nullable),
            default => new ReturnType(ReturnKind::Mapped, $type->isBuiltin() ? $name : ltrim($name, '\\'), $nullable),
        };
    }

    /**
     * Extracts the type of a PHPDoc tag, keeping generics and shapes intact.
     */
    public static function docType(string $docComment, string $tag): ?string
    {
        if (1 !== preg_match('/@'.$tag.'\s+(.+)$/m', $docComment, $match)) {
            return null;
        }
        $line = trim($match[1]);
        $depth = 0;
        $type = '';
        foreach (str_split($line) as $char) {
            if (0 === $depth && (' ' === $char || '*' === $char) && '' !== $type && !str_ends_with($type, ':') && !str_ends_with($type, ',') && !str_ends_with($type, '|')) {
                break;
            }
            $depth += match ($char) {
                '<', '{', '(' => 1,
                '>', '}', ')' => -1,
                default => 0,
            };
            $type .= $char;
        }

        return '' === trim($type) ? null : trim($type);
    }

    /**
     * The item type is the last type argument, except for `Generator<TKey, TValue, TSend, TReturn>`
     * where it is the second one.
     */
    private static function genericArgument(?string $doc, string $key, string $expected, bool $generator = false): string
    {
        if (null === $doc || 1 !== preg_match('/<(.+)>$/s', $doc, $match)) {
            throw new InvalidDefinition(sprintf('%s: declare the item type in PHPDoc as @return %s.', $key, $expected), 1794700023);
        }
        $arguments = [];
        $depth = 0;
        $start = 0;
        $inner = $match[1];
        $length = strlen($inner);
        for ($i = 0; $i < $length; ++$i) {
            $depth += match ($inner[$i]) {
                '<', '{', '(' => 1,
                '>', '}', ')' => -1,
                default => 0,
            };
            if (0 === $depth && ',' === $inner[$i]) {
                $arguments[] = trim(substr($inner, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $arguments[] = trim(substr($inner, $start));

        return $generator && count($arguments) >= 2 ? $arguments[1] : $arguments[count($arguments) - 1];
    }
}
