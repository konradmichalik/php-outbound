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

use function array_key_exists;
use function array_push;
use function array_shift;
use function in_array;
use function is_array;
use function is_string;

/**
 * SchemaReferences.
 *
 * Reads a part of a spec for the components it refers to and for `readOnly` and `writeOnly` flags, on a property or on
 * a component that a property refers to. It does not follow a reference.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SchemaReferences
{
    /**
     * @param array<array-key, array<string, mixed>> $schemas
     */
    public function __construct(private array $schemas) {}

    /**
     * @param array<mixed> $node
     *
     * @return array{0: bool, 1: list<string>} whether a flag is set, and the names of the components the node refers to
     */
    public function of(array $node): array
    {
        $flagged = false;
        $references = [];
        foreach ($node as $key => $value) {
            [$flag, $names] = $this->entry((string) $key, $value);
            $flagged = $flagged || $flag;
            array_push($references, ...$names);
        }

        return [$flagged, $references];
    }

    /**
     * The components that the schemas refer to, and those that these refer to in turn.
     *
     * @param list<array<mixed>> $roots
     *
     * @return array<string, true>
     */
    public function reachable(array $roots): array
    {
        $queue = [];
        foreach ($roots as $root) {
            array_push($queue, ...$this->of($root)[1]);
        }
        $reached = [];
        while (null !== $name = array_shift($queue)) {
            if (!isset($reached[$name]) && array_key_exists($name, $this->schemas)) {
                $reached[$name] = true;
                array_push($queue, ...$this->of($this->schemas[$name])[1]);
            }
        }

        return $reached;
    }

    /**
     * Whether a schema is flagged as read-only or write-only itself.
     *
     * @param array<mixed> $schema
     */
    private static function isFlagged(array $schema): bool
    {
        return true === ($schema['readOnly'] ?? false) || true === ($schema['writeOnly'] ?? false);
    }

    /**
     * @return array{0: bool, 1: list<string>}
     */
    private function entry(string $key, mixed $value): array
    {
        if (in_array($key, ['example', 'examples', 'default', 'enum', 'const'], true)) {
            return [false, []];
        }
        if ('$ref' === $key && is_string($value)) {
            $name = TypeResolver::referenceName($value);

            return [self::isFlagged($this->schemas[$name] ?? []), [$name]];
        }
        if (is_array($value)) {
            return $this->of($value);
        }

        return [in_array($key, ['readOnly', 'writeOnly'], true) && true === $value, []];
    }
}
