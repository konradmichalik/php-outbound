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

namespace KonradMichalik\Outbound\Tests\Support;

use SebastianBergmann\Diff\Differ;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

use function class_exists;

/**
 * Skips a test when an optional package is missing, as in the minimal installation of the CI job.
 */
trait RequiresOptionalPackages
{
    private function requireYaml(): void
    {
        if (!class_exists(Yaml::class)) {
            self::markTestSkipped('symfony/yaml is not installed.');
        }
    }

    private function requireDiffer(): void
    {
        if (!class_exists(Differ::class)) {
            self::markTestSkipped('sebastian/diff is not installed.');
        }
    }

    private function requireDependencyInjection(): void
    {
        if (!class_exists(ContainerBuilder::class)) {
            self::markTestSkipped('symfony/dependency-injection is not installed.');
        }
    }
}
