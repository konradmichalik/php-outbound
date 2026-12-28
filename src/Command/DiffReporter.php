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

use KonradMichalik\Outbound\Exception\MissingPackage;
use KonradMichalik\Outbound\Support\ConsoleText;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\StrictUnifiedDiffOutputBuilder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

use function class_exists;
use function file_get_contents;
use function is_file;
use function rtrim;
use function sprintf;
use function substr_count;

/**
 * DiffReporter.
 *
 * Compares generated files with the ones on disk and writes nothing.
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DiffReporter
{
    /**
     * @param array<string, string> $files           the code by its path below the directory
     * @param bool|null             $differInstalled `null` looks for sebastian/diff, a value stands in for it in tests
     *
     * @throws MissingPackage when sebastian/diff is not installed
     */
    public static function report(array $files, string $directory, OutputInterface $output, ?bool $differInstalled = null): int
    {
        if (!($differInstalled ?? class_exists(Differ::class))) {
            throw new MissingPackage('--diff needs sebastian/diff. Run "composer require sebastian/diff" or leave --diff out.', 1794700291);
        }
        if ('' === $directory) {
            $output->writeln('<error>--output is required.</error>');

            return Command::INVALID;
        }
        $counts = ['changed' => 0, 'new' => 0, 'identical' => 0];
        foreach ($files as $name => $code) {
            ++$counts[self::compare(rtrim($directory, '/').'/'.$name, $code, $output)];
        }
        $output->writeln(sprintf('%d changed, %d new, %d identical.', $counts['changed'], $counts['new'], $counts['identical']));

        return 0 === $counts['changed'] + $counts['new'] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return 'changed'|'identical'|'new'
     */
    private static function compare(string $target, string $code, OutputInterface $output): string
    {
        if (!is_file($target)) {
            $lines = '' === $code ? 0 : substr_count(rtrim($code, "\n"), "\n") + 1;
            $output->writeln(sprintf('<info>new</info> %s (%d %s)', OutputFormatter::escape($target), $lines, 1 === $lines ? 'line' : 'lines'));

            return 'new';
        }
        $existing = (string) file_get_contents($target);
        if ($existing === $code) {
            return 'identical';
        }
        $output->writeln(sprintf('<comment>changed</comment> %s', OutputFormatter::escape($target)));
        $diff = (new Differ(new StrictUnifiedDiffOutputBuilder(['fromFile' => $target, 'toFile' => $target.' (generated)'])))->diff($existing, $code);
        $output->writeln(ConsoleText::printable(rtrim($diff, "\n"), true), OutputInterface::OUTPUT_RAW);

        return 'changed';
    }
}
