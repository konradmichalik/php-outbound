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

namespace KonradMichalik\Outbound\Command;

use KonradMichalik\Outbound\Spec\SpecLoader;
use Symfony\Component\Console\Output\{ConsoleOutputInterface, OutputInterface};

use function sprintf;

/**
 * UnresolvedRefs.
 *
 * The note about `$ref` into other documents that were not read, on the error stream so reports stay clean.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class UnresolvedRefs
{
    /**
     * @param array<mixed> $spec
     */
    public static function report(OutputInterface $output, array $spec): void
    {
        $count = SpecLoader::externalRefs($spec);
        if (0 === $count) {
            return;
        }
        $target = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $target->writeln(sprintf('<comment>%d $ref into other documents could not be read and are left as they are. Files must lie below the folder of the spec, https URLs are only read with --resolve-refs.</comment>', $count));
    }
}
