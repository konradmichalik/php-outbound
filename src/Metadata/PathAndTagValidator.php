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

use BackedEnum;
use KonradMichalik\Outbound\Cache\CacheTags;
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

use function in_array;
use function sprintf;

/**
 * PathAndTagValidator.
 *
 * Checks that path parameters match the placeholders of the path and that
 * cache tag templates only use parameters that can be part of a tag.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class PathAndTagValidator
{
    /**
     * @param list<string> $placeholders
     * @param list<string> $bound
     */
    public static function path(string $key, string $path, ReflectionParameter $parameter, string $name, array $placeholders, array $bound): void
    {
        if (!in_array($name, $placeholders, true)) {
            throw new InvalidDefinition(sprintf('%s: #[Path] "%s" has no placeholder in "%s".', $key, $name, $path), 1794700015);
        }
        if (in_array($name, $bound, true)) {
            throw new InvalidDefinition(sprintf('%s: placeholder {%s} is bound by more than one parameter.', $key, $name), 1794700042);
        }
        // Untyped and mixed parameters allow null as well, but are not declared nullable.
        $type = $parameter->getType();
        $nullable = $type instanceof ReflectionType && $type->allowsNull() && !($type instanceof ReflectionNamedType && 'mixed' === $type->getName());
        if ($nullable || ($parameter->isDefaultValueAvailable() && null === $parameter->getDefaultValue())) {
            throw new InvalidDefinition(sprintf('%s: path parameter $%s must not be nullable, an empty segment would change the URL.', $key, $parameter->getName()), 1794700043);
        }
    }

    /**
     * Every placeholder must be a non-nullable int, string or backed enum
     * parameter, and the static part must be a valid TYPO3 cache tag.
     *
     * @param list<string> $templates
     */
    public static function tags(string $key, string $attribute, array $templates, ReflectionMethod $method): void
    {
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }
        foreach ($templates as $template) {
            if (1 !== preg_match(CacheTags::PATTERN, CacheTags::staticPart($template))) {
                throw new InvalidDefinition(sprintf('%s: %s tag "%s" may only contain letters, digits, _, -, %% and & besides {placeholders}.', $key, $attribute, $template), 1794700031);
            }
            foreach (CacheTags::placeholders($template) as $name) {
                $parameter = $parameters[$name] ?? throw new InvalidDefinition(sprintf('%s: %s tag "%s" uses {%s}, but the method has no such parameter.', $key, $attribute, $template, $name), 1794700032);
                if (!self::isTagPlaceholderType($parameter->getType())) {
                    throw new InvalidDefinition(sprintf('%s: %s tag placeholder {%s} needs a non-nullable int, string or backed enum parameter.', $key, $attribute, $name), 1794700033);
                }
            }
        }
    }

    private static function isTagPlaceholderType(?ReflectionType $type): bool
    {
        return $type instanceof ReflectionNamedType
            && !$type->allowsNull()
            && (in_array($type->getName(), ['int', 'string'], true) || is_subclass_of($type->getName(), BackedEnum::class));
    }
}
