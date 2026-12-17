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

use KonradMichalik\Outbound\Attribute\{Connection, Resource};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

use function file_get_contents;
use function interface_exists;
use function is_dir;
use function sprintf;

/**
 * InterfaceScanner.
 *
 * Finds the API interfaces (#[Connection] or #[Resource]) below a directory,
 * without a container. The Symfony integration and any other one register
 * what it returns.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class InterfaceScanner
{
    /**
     * @return list<class-string>
     */
    public static function scan(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new InvalidDefinition(sprintf('Directory "%s" does not exist.', $directory), 1794700180);
        }
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            $interface = self::interfaceIn((string) file_get_contents($file->getPathname()));
            if (null === $interface || !interface_exists($interface)) {
                continue;
            }
            if (!self::isApi(new ReflectionClass($interface))) {
                continue;
            }
            $found[] = $interface;
        }

        return $found;
    }

    /**
     * @param ReflectionClass<object> $reflection
     */
    public static function isApi(ReflectionClass $reflection): bool
    {
        return $reflection->isInterface()
            && ([] !== $reflection->getAttributes(Connection::class) || [] !== $reflection->getAttributes(Resource::class));
    }

    /**
     * @return class-string|null
     */
    private static function interfaceIn(string $code): ?string
    {
        // Tokens, not a regex: an attribute on the same line, a bracketed namespace or
        // the word "interface" in a comment must not change the result.
        $tokens = PhpToken::tokenize($code);
        $namespace = '';
        foreach ($tokens as $index => $token) {
            if ($token->is(\T_NAMESPACE)) {
                $name = self::nextToken($tokens, $index);
                $namespace = null !== $name && $name->is([\T_NAME_QUALIFIED, \T_STRING]) ? $name->text.'\\' : '';
            }
            if ($token->is(\T_INTERFACE)) {
                $name = self::nextToken($tokens, $index);
                if (null === $name || !$name->is(\T_STRING)) {
                    return null;
                }

                /** @var class-string $interface */
                $interface = $namespace.$name->text;

                return $interface;
            }
        }

        return null;
    }

    /**
     * @param array<PhpToken> $tokens
     */
    private static function nextToken(array $tokens, int $index): ?PhpToken
    {
        for ($next = $index + 1; isset($tokens[$next]); ++$next) {
            if (!$tokens[$next]->isIgnorable()) {
                return $tokens[$next];
            }
        }

        return null;
    }
}
