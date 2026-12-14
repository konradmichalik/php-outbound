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

use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

use function array_filter;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function preg_match;
use function sprintf;
use function str_ends_with;
use function strtolower;

use const ARRAY_FILTER_USE_KEY;
use const JSON_THROW_ON_ERROR;

/**
 * SpecLoader.
 *
 * Reads an OpenAPI document from a JSON or YAML file.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecLoader
{
    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException when the source cannot be read or is not an OpenAPI document
     */
    public function load(string $source): array
    {
        if (1 === preg_match('#^[a-z][a-z0-9+.-]*://#i', $source)) {
            throw new InvalidArgumentException('Downloading a spec is not supported, pass a file.', 1794700249);
        }
        try {
            if (!is_file($source)) {
                throw new InvalidArgumentException('no such file');
            }
            $spec = str_ends_with(strtolower($source), '.json') ? json_decode((string) file_get_contents($source), true, 512, JSON_THROW_ON_ERROR) : Yaml::parseFile($source);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException(sprintf('Cannot read %s: %s', $source, $exception->getMessage()), 1794700250, $exception);
        }
        if (!is_array($spec) || !is_string($spec['openapi'] ?? null) || !str_starts_with($spec['openapi'], '3.')) {
            throw new InvalidArgumentException(sprintf('%s is not an OpenAPI 3 document.', $source), 1794700251);
        }

        return array_filter($spec, is_string(...), ARRAY_FILTER_USE_KEY);
    }
}
