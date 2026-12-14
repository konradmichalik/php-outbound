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

use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Yaml;
use Throwable;

use function file_get_contents;
use function is_array;
use function json_decode;
use function str_ends_with;

/**
 * GenerateCommand.
 *
 *     outbound:generate --from=openapi.yaml --name=Petstore --namespace='Vendor\Site\Petstore' --output=Classes/Petstore
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class GenerateCommand extends Command
{
    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            Generates the connection interface, one resource interface per tag and DTOs and enums
            from an OpenAPI 3 document in JSON or YAML. --name gives the connection interface
            (Petstore becomes PetstoreApi, connection "petstore"); interfaces go to the \Api,
            DTOs to the \Dto sub-namespace.

              <info>%command.full_name% --from=openapi.yaml --name=Petstore --namespace='Vendor\Site\Petstore' --output=Classes/Petstore</info>

            Without --force, existing files are skipped and the exit code is 1. Review the
            generated code, especially authentication, pagination and caching, which OpenAPI does
            not describe fully.
            HELP);
        $this->addOption('from', null, InputOption::VALUE_REQUIRED, 'OpenAPI 3 document, JSON or YAML')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the API, e.g. Petstore (gives PetstoreApi and connection "petstore")')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Root namespace; interfaces go to \\Api, DTOs to \\Dto')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Target directory')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $from = OptionText::of($input->getOption('from'));
        try {
            $spec = str_ends_with($from, '.json') ? json_decode((string) file_get_contents($from), true) : Yaml::parseFile($from);
        } catch (Throwable $exception) {
            $output->writeln('<error>Cannot read '.$from.': '.$exception->getMessage().'</error>');

            return Command::INVALID;
        }
        if (!is_array($spec)) {
            $output->writeln('<error>'.$from.' is not an OpenAPI document.</error>');

            return Command::INVALID;
        }
        /** @var array<string, mixed> $spec */
        $files = (new OpenApiGenerator())->generate($spec, OptionText::of($input->getOption('namespace')), OptionText::of($input->getOption('name')));

        return Writer::write($files, OptionText::of($input->getOption('output')), true === $input->getOption('force'), $output, static fn (string $path): string => $path);
    }
}
