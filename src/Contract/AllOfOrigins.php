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

use Closure;
use KonradMichalik\Outbound\Spec\Pointer;

use function array_keys;
use function array_replace;
use function array_values;
use function is_array;
use function is_string;
use function sprintf;

/**
 * AllOfOrigins.
 *
 * Where each property of a schema with `allOf` is declared, so a finding of the merged schema can point at the
 * member that holds the property. Like in the merge, the last member that declares a property wins.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class AllOfOrigins
{
    /** The key under which a merged schema carries them. */
    public const string KEY = 'x-outbound-origins';

    private const int MAX_DEPTH = 8;

    /**
     * @param Closure(string): ?array<mixed> $named the schema a reference of the document stands for
     */
    public function __construct(
        private Closure $named,
    ) {}

    /**
     * @param array<mixed> $schema a merged schema
     *
     * @return array<string, string> property name => JSON pointer of its schema
     */
    public static function read(array $schema): array
    {
        $origins = [];
        foreach (is_array($schema[self::KEY] ?? null) ? $schema[self::KEY] : [] as $name => $pointer) {
            if (is_string($pointer)) {
                $origins[(string) $name] = $pointer;
            }
        }

        return $origins;
    }

    /**
     * @param array<mixed> $schema
     *
     * @return array<string, string> property name => JSON pointer of its schema
     */
    public function of(array $schema, string $pointer, int $depth = 0): array
    {
        $origins = [];
        foreach ($depth < self::MAX_DEPTH && is_array($schema['allOf'] ?? null) ? array_values($schema['allOf']) : [] as $index => $member) {
            [$resolved, $where] = $this->member($member, sprintf('%s/allOf/%d', $pointer, $index));
            $origins = array_replace($origins, null === $resolved ? [] : $this->of($resolved, $where, $depth + 1));
        }
        foreach (is_array($schema['properties'] ?? null) ? array_keys($schema['properties']) : [] as $name) {
            $origins[(string) $name] = sprintf('%s/properties/%s', $pointer, Pointer::escape((string) $name));
        }

        return $origins;
    }

    /**
     * @return array{0: array<mixed>|null, 1: string} the schema of a member, behind its references, and where it lives
     */
    private function member(mixed $member, string $pointer): array
    {
        for ($depth = 0; $depth < self::MAX_DEPTH && is_array($member) && is_string($member['$ref'] ?? null); ++$depth) {
            $pointer = $member['$ref'];
            $member = ($this->named)($pointer);
        }

        return [is_array($member) && !is_string($member['$ref'] ?? null) ? $member : null, $pointer];
    }
}
