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

namespace KonradMichalik\Outbound\Spec;

use Closure;
use KonradMichalik\Outbound\Exception\MissingPackage;
use Throwable;

use function array_diff_key;
use function array_key_exists;
use function array_map;
use function array_pop;
use function array_slice;
use function count;
use function dirname;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function parse_url;
use function preg_match;
use function rawurldecode;
use function realpath;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;

use const DIRECTORY_SEPARATOR;
use const PATHINFO_FILENAME;
use const PHP_URL_PATH;

/**
 * RefBundler.
 *
 * Moves what a `$ref` into another document names into the spec. A reference to `<kind>/<name>` of the other document (`#/schemas/Problem`
 * or `#/components/schemas/Problem`) becomes a component of the spec, any other place is copied where it is used. A file is only read below
 * the folder of the spec, an https URL only when remote documents are allowed. What cannot be read keeps its `$ref`. One instance bundles one spec.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class RefBundler
{
    public const int MAX_DOCUMENTS = 20;
    public const int MAX_NODES = 100_000;

    /** @var list<string> keys whose value is data, a `$ref` in there is no reference */
    private const array DATA = ['example', 'default', 'enum', 'const'];

    private const array KINDS = ['schemas', 'responses', 'parameters', 'examples', 'requestBodies', 'headers', 'securitySchemes', 'links', 'callbacks'];

    /** @var array<string, array<mixed>|null> the documents asked for, `null` for one that could not be read */
    private array $documents = [];

    /** @var array<string, string> the `$ref` of places that refer back to themselves */
    private array $recursive = [];

    /** @var array<string, string> the `$ref` a place of another document was given */
    private array $moved = [];

    /** @var array<string, array<string, mixed>> the components that were moved, by kind and name */
    private array $components = [];

    /** @var list<string> the places being copied, a reference back to one of them is left alone */
    private array $copying = [];

    private string $root = '';

    private string $rootLocation = '';

    private int $budget = self::MAX_NODES;

    /** @var array<mixed> */
    private array $specComponents = [];

    /**
     * @param Closure(string): array<mixed> $fetch reads the document at a path or https URL, throws when it cannot
     */
    public function __construct(
        private readonly Closure $fetch,
        private readonly bool $remote,
    ) {}

    /**
     * @param array<string, mixed> $spec
     * @param string               $source path or URL the spec was read from
     *
     * @return array<string, mixed>
     */
    public function bundle(array $spec, string $source): array
    {
        $this->specComponents = is_array($spec['components'] ?? null) ? $spec['components'] : [];
        $this->root = self::isUrl($source) ? '' : (string) realpath(dirname($source));
        $base = self::isUrl($source) ? $source : (string) realpath($source);
        $this->rootLocation = $base;

        /** @var array<string, mixed> $bundled */
        $bundled = $this->walk($spec, $base, true);
        foreach ($this->components as $kind => $components) {
            /** @var array<string, mixed> $existing */
            $existing = is_array($bundled['components'] ?? null) ? $bundled['components'] : [];
            $bundled['components'] = [...$existing, $kind => [...(is_array($existing[$kind] ?? null) ? $existing[$kind] : []), ...$components]];
        }

        return $bundled;
    }

    /**
     * @param string $base the document the node was read from
     * @param bool   $main whether that is the spec itself, whose own `#/` references stay as they are
     */
    private function walk(mixed $node, string $base, bool $main): mixed
    {
        if (!is_array($node) || $this->spent($main)) {
            return $node;
        }
        $reference = $node['$ref'] ?? null;
        if (is_string($reference) && (!$main || !str_starts_with($reference, '#'))) {
            $followed = $this->follow($reference, $base);

            return null === $followed ? $node : [...$followed, ...array_diff_key($node, ['$ref' => true])];
        }
        foreach ($node as $key => $value) {
            if (!self::isData((string) $key)) {
                $node[$key] = $this->walk($value, $base, $main);
            }
        }

        return $node;
    }

    /**
     * Whether the nodes read from other documents are used up.
     */
    private function spent(bool $main): bool
    {
        return !$main && --$this->budget < 0;
    }

    private static function isData(string $key): bool
    {
        return in_array($key, self::DATA, true) || str_starts_with($key, 'x-');
    }

    /**
     * @return array<mixed>|null the replacement of the reference, `null` when it cannot be followed
     */
    private function follow(string $reference, string $base): ?array
    {
        [$path, $fragment] = [...explode('#', $reference, 2), ''];
        $location = '' === $path ? $base : $this->locate($path, $base);
        $document = null === $location ? null : $this->document($location);
        if (null === $location || null === $document) {
            return null;
        }
        if ($location === $this->rootLocation) {
            return '' === $fragment ? null : ['$ref' => '#'.$fragment];
        }
        $segments = self::segments($fragment);
        $node = self::pick($document, $segments);
        if (null === $node) {
            return null;
        }
        $key = $location.'#'.$fragment;
        if (isset($this->moved[$key])) {
            return ['$ref' => $this->moved[$key]];
        }

        return $this->place($key, $location, $node, 'components' === ($segments[0] ?? null) ? array_slice($segments, 1) : $segments);
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $local the place in the document without `components`
     *
     * @return array<mixed>|null
     */
    private function place(string $key, string $location, array $node, array $local): ?array
    {
        if (2 === count($local) && in_array($local[0], self::KINDS, true)) {
            $this->moved[$key] = sprintf('#/components/%s/%s', $local[0], str_replace(['~', '/'], ['~0', '~1'], $name = $this->free($local[0], $local[1])));
            $this->components[$local[0]][$name] = [];
            $this->components[$local[0]][$name] = $this->walk($node, $location, false);

            return ['$ref' => $this->moved[$key]];
        }
        if (in_array($key, $this->copying, true)) {
            return ['$ref' => $this->recursive[$key] ??= $this->reserve($location, $local)];
        }
        $this->copying[] = $key;
        $copy = $this->walk($node, $location, false);
        array_pop($this->copying);
        if (isset($this->recursive[$key])) {
            $this->components['schemas'][substr($this->recursive[$key], strlen('#/components/schemas/'))] = $copy;

            return ['$ref' => $this->recursive[$key]];
        }

        return is_array($copy) ? $copy : null;
    }

    /**
     * A place that refers back to itself cannot be copied, it becomes a schema component named after it.
     *
     * @param list<string> $local
     */
    private function reserve(string $location, array $local): string
    {
        $name = $this->free('schemas', [] === $local ? (pathinfo((string) parse_url($location, PHP_URL_PATH), PATHINFO_FILENAME) ?: 'Document') : $local[count($local) - 1]);
        $this->components['schemas'][$name] = [];

        return '#/components/schemas/'.$name;
    }

    private function free(string $kind, string $name): string
    {
        $free = $name;
        for ($suffix = 2; $this->taken($kind, $free); ++$suffix) {
            $free = $name.$suffix;
        }

        return $free;
    }

    private function taken(string $kind, string $name): bool
    {
        $own = $this->specComponents[$kind] ?? null;

        return isset($this->components[$kind][$name]) || (is_array($own) && array_key_exists($name, $own));
    }

    /**
     * @return list<string>
     */
    private static function segments(string $fragment): array
    {
        return '' === $fragment ? [] : array_map(static fn (string $segment): string => str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment)), array_slice(explode('/', $fragment), 1));
    }

    /**
     * @param array<mixed> $document
     * @param list<string> $segments
     *
     * @return array<mixed>|null
     */
    private static function pick(array $document, array $segments): ?array
    {
        $node = $document;
        foreach ($segments as $segment) {
            if (!is_array($node) || !array_key_exists($segment, $node)) {
                return null;
            }
            $node = $node[$segment];
        }

        return is_array($node) ? $node : null;
    }

    /**
     * @return array<mixed>|null
     */
    private function document(string $location): ?array
    {
        if (array_key_exists($location, $this->documents)) {
            return $this->documents[$location];
        }
        if (count($this->documents) >= self::MAX_DOCUMENTS) {
            return null;
        }
        try {
            return $this->documents[$location] = ($this->fetch)($location);
        } catch (MissingPackage $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->documents[$location] = null;
        }
    }

    /**
     * The file or https URL a reference names, `null` when it may not be read.
     */
    private function locate(string $path, string $base): ?string
    {
        if (str_contains($path, "\0")) {
            return null;
        }
        if (1 === preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
            return $this->remote && str_starts_with(strtolower($path), 'https://') ? $path : null;
        }
        if (self::isUrl($base)) {
            return $this->remote ? self::join($base, $path) : null;
        }
        $file = realpath(dirname($base).DIRECTORY_SEPARATOR.$path);

        return false !== $file && str_starts_with($file, rtrim($this->root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) ? $file : null;
    }

    private static function isUrl(string $source): bool
    {
        return str_starts_with(strtolower($source), 'https://');
    }

    private static function join(string $base, string $path): ?string
    {
        $parts = parse_url($base);
        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $segments = str_starts_with($path, '/') ? [] : explode('/', dirname($parts['path'] ?? '/'));
        foreach (explode('/', $path) as $segment) {
            if ('..' === $segment) {
                array_pop($segments);
            } elseif ('.' !== $segment) {
                $segments[] = $segment;
            }
        }

        return sprintf('%s://%s%s%s', $parts['scheme'], $parts['host'], isset($parts['port']) ? ':'.$parts['port'] : '', '/'.ltrim(implode('/', $segments), '/'));
    }
}
