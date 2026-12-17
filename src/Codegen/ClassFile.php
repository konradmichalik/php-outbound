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

use KonradMichalik\Outbound\Enum\QueryStyle;

use function array_filter;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function ltrim;
use function mb_scrub;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_split;
use function rtrim;
use function sort;
use function sprintf;
use function str_contains;
use function str_replace;
use function strrpos;
use function strtolower;
use function substr;
use function trim;
use function usort;
use function var_export;

/**
 * ClassFile.
 *
 * Renders a readonly DTO or a backed enum. Values are always exported with
 * var_export(), never interpolated.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ClassFile
{
    /**
     * Text from a spec is untrusted: it must not be able to close the comment it is placed in.
     * Invalid UTF-8 is replaced, control characters other than tab and newline and the
     * bidirectional overrides that can disguise code are dropped, a comment terminator is defused.
     */
    public static function docText(string $text): string
    {
        $text = (string) preg_replace('/(?![\t\n])\p{Cc}|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', mb_scrub(str_replace("\r", '', $text)));

        return trim((string) preg_replace('/^@/m', '\\\\@', str_replace('*/', '*\\/', $text)));
    }

    /**
     * Same, collapsed to a single line, for places that prefix only one line.
     */
    public static function docLine(string $text): string
    {
        return (string) preg_replace('/\s+/', ' ', self::docText($text));
    }

    /**
     * The first paragraph of a longer text, on one line; null where there is no text.
     */
    public static function firstParagraph(?string $text): ?string
    {
        if (null === $text) {
            return null;
        }
        $paragraphs = preg_split('/\n[ \t]*\n/', self::docText($text), 2);
        $line = self::docLine(false === $paragraphs ? '' : $paragraphs[0]);

        return '' === $line ? null : $line;
    }

    /**
     * @param list<array{name: string, type: string, doc: ?string, optional: bool, description?: ?string, sensitive?: bool}> $properties
     * @param list<string>                                                                                                   $implements
     */
    public static function dto(string $namespace, string $class, array $properties, ?string $description = null, array $implements = [], ?string $origin = null): string
    {
        usort($properties, static fn (array $a, array $b): int => (int) $a['optional'] <=> (int) $b['optional']);
        $docs = [];
        $parameters = [];
        foreach ($properties as $property) {
            $type = self::parameterType($property['type'], $property['optional']);
            $text = self::firstParagraph($property['description'] ?? null);
            if (null !== $property['doc'] || null !== $text) {
                // Valinor maps by the PHPDoc type, which has to admit the null of a nullable parameter.
                $doc = self::docType($property['doc'] ?? ltrim($property['type'], '?'), $type);
                $docs[] = rtrim(sprintf('     * @param %s $%s %s', $doc, $property['name'], $text ?? ''));
            }
            $parameters[] = sprintf('        %spublic %s $%s%s,', self::sensitive($property), $type, $property['name'], $property['optional'] ? ' = null' : '');
        }
        $docBlock = [] !== $docs ? "    /**\n".implode("\n", $docs)."\n     */\n" : '';

        $body = sprintf(
            "%sfinal readonly class %s%s\n{\n%s    public function __construct(\n%s\n    ) {}\n}\n",
            self::classDoc(null === $description ? null : self::docText($description), $origin),
            $class,
            [] !== $implements ? ' implements '.implode(', ', $implements) : '',
            $docBlock,
            implode("\n", $parameters),
        );

        return self::withSensitive($namespace, $class, $properties, $body);
    }

    public static function contract(string $namespace, string $class): string
    {
        return self::file($namespace, sprintf("interface %s {}\n", $class));
    }

    /**
     * @param array<string, string> $variants the class by the value of the discriminator property
     */
    public static function resolver(string $namespace, string $class, string $contract, string $property, array $variants): string
    {
        $classes = array_unique($variants);
        $arms = [];
        foreach ($variants as $value => $variant) {
            $arms[] = sprintf('            %s => %s::class,', var_export("{$value}", true), $variant);
        }
        $arms[] = sprintf("            default => throw new \\InvalidArgumentException('Unknown %s type.'),", $contract);

        return self::file($namespace, sprintf(
            "final class %s\n{\n    /**\n     * @return %s\n     */\n    public static function resolve(string $%s): string\n    {\n        return match ($%s) {\n%s\n        };\n    }\n}\n",
            $class,
            implode('|', array_map(static fn (string $variant): string => 'class-string<'.$variant.'>', $classes)),
            $property,
            $property,
            implode("\n", $arms),
        ));
    }

    /**
     * @param list<string> $values
     */
    public static function enum(string $namespace, string $class, array $values, ?string $description = null, ?string $origin = null): string
    {
        $cases = [];
        foreach (Names::enumCases($values) as $index => $case) {
            $cases[] = sprintf('    case %s = %s;', $case, var_export($values[$index], true));
        }

        return self::file($namespace, sprintf("%senum %s: string\n{\n%s\n}\n", self::classDoc(self::firstParagraph($description), $origin), $class, implode("\n", $cases)));
    }

    /**
     * Attributes are built as `#[Outbound\Name` and imported here by their own name. A name
     * that clashes with an imported or declared class stays fully qualified instead.
     *
     * @param list<string> $uses
     */
    public static function withAttributes(string $namespace, string $body, array $uses, string ...$declared): string
    {
        $uses = array_values(array_filter($uses, static fn (string $use): bool => 1 === preg_match('/\b'.substr($use, (int) strrpos('\\'.$use, '\\')).'\b/', $body)));
        $taken = array_map(strtolower(...), [...$declared, ...array_map(static fn (string $use): string => substr($use, (int) strrpos('\\'.$use, '\\')), $uses)]);
        preg_match_all('/#\[Outbound\\\\(\w+)/', $body, $matches);
        foreach (array_unique($matches[1]) as $name) {
            $class = 'KonradMichalik\\Outbound\\Attribute\\'.$name;
            if (in_array(strtolower($name), $taken, true)) {
                $body = (string) preg_replace('/#\\[Outbound\\\\'.$name.'\\b/', '#[\\\\'.str_replace('\\', '\\\\', $class), $body);
                continue;
            }
            $body = (string) preg_replace('/#\\[Outbound\\\\'.$name.'\\b/', '#['.$name, $body);
            $uses[] = $class;
        }
        if (str_contains($body, 'QueryStyle::')) {
            $uses[] = QueryStyle::class;
        }
        $uses = array_values(array_unique($uses));
        sort($uses);

        return self::file($namespace, $body, $uses);
    }

    /**
     * @param array{sensitive?: bool} $property
     */
    private static function sensitive(array $property): string
    {
        return ($property['sensitive'] ?? false) ? '#[Outbound\\Sensitive] ' : '';
    }

    /**
     * Imports `#[Sensitive]` where a property uses it. A DTO named like the attribute, as a type of a property, keeps the name.
     *
     * @param list<array{name: string, type: string, doc: ?string, optional: bool, description?: ?string, sensitive?: bool}> $properties
     */
    private static function withSensitive(string $namespace, string $class, array $properties, string $body): string
    {
        if (!str_contains($body, '#[Outbound\\Sensitive]')) {
            return self::file($namespace, $body);
        }
        $types = array_merge(...array_map(static fn (array $property): array => preg_split('/\W+/', $property['type'].' '.($property['doc'] ?? '')) ?: [], $properties));

        return self::withAttributes($namespace, $body, [], $class, ...$types);
    }

    /**
     * The docblock of a DTO or enum: its description, then where in the spec a type the generator named itself is declared.
     *
     * @param ?string $text   already safe for a comment
     * @param ?string $origin where the spec declares it, for example "`GET /pet`, request body"
     */
    private static function classDoc(?string $text, ?string $origin): string
    {
        $paragraphs = array_filter([$text, null === $origin ? null : 'Declared in the spec at '.self::docLine($origin).'.'], static fn (?string $paragraph): bool => null !== $paragraph);
        if ([] === $paragraphs) {
            return '';
        }
        $lines = array_map(static fn (string $line): string => '' === $line ? ' *' : ' * '.$line, explode("\n", implode("\n\n", $paragraphs)));

        return "/**\n".implode("\n", $lines)."\n */\n";
    }

    /**
     * @param list<string> $uses
     */
    private static function file(string $namespace, string $body, array $uses = []): string
    {
        $imports = [] !== $uses ? implode("\n", array_map(static fn (string $use): string => 'use '.$use.';', $uses))."\n\n" : '';

        return sprintf("<?php\n\ndeclare(strict_types=1);\n\n/**\n * @generated by outbound\n */\n\nnamespace %s;\n\n%s%s", $namespace, $imports, $body);
    }

    private static function docType(string $doc, string $type): string
    {
        $nullable = str_starts_with($type, '?') || str_ends_with($type, '|null');

        return $nullable && !str_ends_with($doc, '|null') ? $doc.'|null' : $doc;
    }

    private static function parameterType(string $type, bool $optional): string
    {
        return $optional ? PhpType::nullable($type) : $type;
    }
}
