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

namespace KonradMichalik\Outbound\Tests\Unit\Petstore;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function dirname;

use const PHP_BINARY;

/**
 * WithoutContainerTest.
 *
 * symfony/dependency-injection is optional, so a call must not touch it. A child
 * process refuses every class of the package and runs a Petstore call.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class WithoutContainerTest extends TestCase
{
    #[Test]
    public function aCallRunsWithoutAnyClassOfSymfonyDependencyInjection(): void
    {
        $autoload = var_export(dirname(__DIR__, 4).'/vendor/autoload.php', true);
        $script = <<<PHP
            require {$autoload};
            spl_autoload_register(static function (string \$class): void {
                if (str_starts_with(\$class, 'Symfony\\\\Component\\\\DependencyInjection\\\\')) {
                    fwrite(STDERR, 'loaded '.\$class);
                    exit(3);
                }
            }, true, true);
            \$pet = KonradMichalik\\Outbound\\Outbound::create()
                ->withTransport(KonradMichalik\\OutboundPetstore\\Transport\\MockPetstore::create())
                ->api(KonradMichalik\\OutboundPetstore\\Api\\PetApi::class)
                ->find(10);
            echo \$pet?->name;
            PHP;

        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame('', $errors);
        self::assertSame('doggie', $output);
        self::assertSame(0, $exitCode);
    }
}
