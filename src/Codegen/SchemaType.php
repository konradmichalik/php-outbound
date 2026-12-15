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

use function array_filter;
use function array_values;
use function count;
use function is_array;
use function is_string;

/**
 * SchemaType.
 *
 * OpenAPI 3.1 lists the types of a schema (`[integer, "null"]`), 3.0 marks it with `nullable: true`.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class SchemaType
{
    /**
     * @param ?string $name the single non-null type, `null` (and never nullable, it is `mixed`) when the schema names several or none
     */
    private function __construct(
        public ?string $name,
        public bool $nullable,
    ) {}

    public function nullableType(string $phpType): string
    {
        return $this->nullable ? '?'.$phpType : $phpType;
    }

    /**
     * @param array<mixed> $schema
     */
    public static function of(array $schema): self
    {
        $type = $schema['type'] ?? 'string';
        $nullable = true === ($schema['nullable'] ?? false);
        if (!is_array($type)) {
            return new self(is_string($type) ? $type : 'string', $nullable);
        }
        $names = array_values(array_filter($type, static fn (mixed $name): bool => is_string($name) && 'null' !== $name));

        if (1 !== count($names)) {
            return new self(null, false);
        }

        return new self($names[0], $nullable || count($names) < count($type));
    }
}
