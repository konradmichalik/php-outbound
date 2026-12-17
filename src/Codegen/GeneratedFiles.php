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

use function array_keys;

/**
 * GeneratedFiles.
 *
 * The files of one generator run by relative path, in the order they were first written. The generator, the type resolver and the writers add to it.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class GeneratedFiles
{
    /** @var array<string, string> */
    private array $files = [];

    public function put(string $path, string $content): void
    {
        $this->files[$path] = $content;
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_keys($this->files);
    }

    /**
     * @return array<string, string> Relative file path => content
     */
    public function all(): array
    {
        return $this->files;
    }
}
