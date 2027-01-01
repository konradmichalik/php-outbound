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

use InvalidArgumentException;
use KonradMichalik\Outbound\Codegen\DtoGenerator;
use KonradMichalik\Outbound\Enum\KeyCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

use function array_map;
use function implode;
use function preg_match;
use function sprintf;

/**
 * MakeDtoCommand.
 *
 *     outbound:make:dto ContactDto --sample=contact.json --namespace='Vendor\Site\Dto' --output=Classes/Dto --key-case=camel
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MakeDtoCommand extends Command
{
    private const string NAME = '[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*';

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            Writes DTO classes for a saved sample response. Nested objects become DTOs of their
            own, lists of objects get an item DTO, and the list properties carry the PHPDoc item
            type Valinor needs. --key-case=camel turns snake_case keys into camelCase properties, none (the default) keeps them.

              <info>%command.full_name% ContactDto --sample=contact.json --namespace='Vendor\Site\Dto' --output=Classes/Dto --key-case=camel</info>

            Without --force, existing files are skipped and the exit code is 1. The sample
            shows one answer only, so review optional and nullable properties before committing.
            HELP);
        $this->addArgument('class', InputArgument::REQUIRED, 'Name of the root DTO class')
            ->addOption('sample', null, InputOption::VALUE_REQUIRED, 'JSON file with a sample response')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Namespace of the generated classes')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Target directory')
            ->addOption('key-case', null, InputOption::VALUE_REQUIRED, 'How response keys become property names: none or camel (snake_case and kebab-case to camelCase)', KeyCase::None->value)
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $keyCase = self::keyCase(OptionText::of($input->getOption('key-case')));
            $class = self::name(OptionText::of($input->getArgument('class')), '/^'.self::NAME.'$/', 'The class');
            $namespace = self::name(OptionText::of($input->getOption('namespace')), '/^('.self::NAME.'(\\\\'.self::NAME.')*)?$/', '--namespace');
        } catch (InvalidArgumentException $exception) {
            $output->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($exception->getMessage())));

            return Command::INVALID;
        }
        $sampleFile = OptionText::of($input->getOption('sample'));
        $contents = is_file($sampleFile) ? file_get_contents($sampleFile) : false;
        $sample = false === $contents ? null : json_decode($contents, true);
        if (null === $sample) {
            $output->writeln('<error>--sample must point to a readable JSON file.</error>');

            return Command::INVALID;
        }
        $files = (new DtoGenerator())->generate($namespace, $class, $sample, KeyCase::Camel === $keyCase);

        return Writer::write($files, OptionText::of($input->getOption('output')), true === $input->getOption('force'), $output, static fn (string $class): string => $class.'.php');
    }

    /**
     * The name becomes a file name and code, so it must be a PHP name and nothing else.
     */
    private static function name(string $value, string $pattern, string $label): string
    {
        return 1 === preg_match($pattern, $value) ? $value : throw new InvalidArgumentException(sprintf('%s must be a PHP class or namespace name.', $label), 1794700370);
    }

    private static function keyCase(string $value): KeyCase
    {
        return KeyCase::tryFrom($value) ?? throw new InvalidArgumentException(sprintf('--key-case must be one of: %s.', implode(', ', array_map(static fn (KeyCase $case): string => $case->value, KeyCase::cases()))), 1794700280);
    }
}
