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

use InvalidArgumentException;
use KonradMichalik\Outbound\Spec\{SpecContract, SpecReader};

use function array_keys;
use function array_map;
use function array_unique;
use function in_array;
use function preg_replace;
use function strtolower;
use function trim;

/**
 * OpenApiGenerator.
 *
 * Generates a base interface (#[Connection] from `servers` and
 * `securitySchemes`), one resource interface per tag and DTOs and enums from
 * `components/schemas`. Credentials are always generated as Secret references,
 * never as values. Output is normal project code to be reviewed and committed.
 *
 * It orchestrates one run: the TypeResolver resolves the types, the AuthWriter the
 * authentication and the InterfaceWriter writes the interfaces. The discriminated
 * unions are the part that spans all of them and stays here.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class OpenApiGenerator
{
    /**
     * @param array<string, mixed> $spec
     * @param list<string>         $tags generate only the operations of these tags and the types they reach, all when empty
     *
     * @return array<string, string> Relative file path => content
     *
     * @throws InvalidArgumentException when a tag has no operation in the spec
     */
    public function generate(array $spec, string $namespace, string $baseName, array $tags = []): array
    {
        $files = new GeneratedFiles();
        $whole = (new SpecReader())->read($spec);
        $contract = (new TagSelection($tags))->apply($whole);
        $namespace = trim($namespace, '\\');
        $base = Names::studly($baseName).'Api';
        $connection = strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', Names::studly($baseName)));
        $auth = new AuthWriter($contract, $connection, $whole);

        [$unions, $resolvers, $implements] = $this->discriminate($contract, $namespace, $files);
        $types = new TypeResolver($contract, $namespace, $files, $unions, $implements);
        $types->components();
        $writer = new InterfaceWriter($contract, $namespace, $types, $auth, $unions, $resolvers);
        // Written last, once the operations have shown whether a type holds `mixed`, but kept first among the files.
        $files->put('Api/'.$base.'.php', '');
        $taken = [$base];
        foreach ($writer->operationsByTag() as $tag => $operations) {
            $resource = Names::resourceInterface($tag, $taken);
            $taken[] = $resource;
            $files->put('Api/'.$resource.'.php', $writer->resource($resource, $base, $operations, $contract->tagDescriptions[$tag] ?? null));
        }
        $files->put('Api/'.$base.'.php', $writer->base($base));

        return $files->all();
    }

    /**
     * The interface and the resolver of every discriminated union, and which interfaces a variant implements.
     *
     * @return array{0: array<string, array{property: string, variants: array<string, string>}>, 1: array<string, string>, 2: array<string, list<string>>} the unions and the resolver class by component name, the interfaces a variant implements by component name
     */
    private function discriminate(SpecContract $contract, string $namespace, GeneratedFiles $files): array
    {
        $unions = (new DiscriminatedUnion($contract->schemas))->all();
        $implements = [];
        $resolvers = [];
        $taken = [];
        foreach (array_keys($contract->schemas) as $name) {
            $taken[] = Names::className("{$name}");
        }
        $namespace .= '\\Dto';
        foreach ($unions as $name => $union) {
            $class = Names::className("{$name}");
            $resolver = $resolvers[$name] = self::freeName($class.'Resolver', $taken);
            $variants = array_map(Names::className(...), $union['variants']);
            foreach (array_unique($variants) as $variant) {
                $implements[$variant][] = $class;
            }
            $files->put('Dto/'.$class.'.php', ClassFile::contract($namespace, $class));
            $files->put('Dto/'.$resolver.'.php', ClassFile::resolver($namespace, $resolver, $class, $union['property'], $variants));
        }

        return [$unions, $resolvers, $implements];
    }

    /**
     * @param list<string> $taken
     */
    private static function freeName(string $name, array &$taken): string
    {
        $free = $name;
        for ($number = 2; in_array($free, $taken, true); ++$number) {
            $free = $name.$number;
        }
        $taken[] = $free;

        return $free;
    }
}
