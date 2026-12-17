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
use KonradMichalik\Outbound\Codegen\OpenApiGenerator;
use KonradMichalik\Outbound\Exception\MissingPackage;
use KonradMichalik\Outbound\Spec\SpecLoader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

use function in_array;
use function trim;

/**
 * GenerateCommand.
 *
 *     outbound:spec:generate Petstore --spec=openapi.yaml --namespace='Vendor\Site\Petstore' --output=Classes/Petstore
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
            from an OpenAPI 3 document, a JSON or YAML file or an https URL. The name argument gives the connection
            interface (Petstore becomes PetstoreApi, connection "petstore"); interfaces go to the \Api,
            DTOs to the \Dto sub-namespace.

              <info>%command.full_name% Petstore --spec=openapi.yaml --namespace='Vendor\Site\Petstore' --output=Classes/Petstore</info>

              <info>%command.full_name% Crm --spec=https://example.com/openapi.json --namespace='Vendor\Crm' --output=src/Crm</info>

            Without --force, existing files are skipped and the exit code is 1. Review the
            generated code, especially authentication, pagination and caching, which OpenAPI does
            not describe fully.

            --tag (repeatable) writes only the interfaces of these tags and the DTOs and enums they
            reach. An operation is selected by any of its tags, operations without a tag by "default",
            and is written to the interface of its first tag. An unknown tag fails and lists
            every tag of the spec. outbound:spec:check reports the
            operations left out as new-operation, severity info.

            --diff writes nothing: it shows what would change in the existing files and which
            files are new, and exits with 1 when there is a difference.
            HELP);
        $this->addArgument('name', InputArgument::REQUIRED, 'Name of the API, e.g. Petstore (gives PetstoreApi and connection "petstore")')
            ->addOption('spec', null, InputOption::VALUE_REQUIRED, 'OpenAPI 3 document, a JSON or YAML file or an https URL')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Root namespace; interfaces go to \\Api, DTOs to \\Dto')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Target directory')
            ->addOption('tag', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Generate only the operations of this tag and the types they reach, repeatable')
            ->addOption('allow-private-network', null, InputOption::VALUE_NONE, 'Allow --spec to be downloaded from a private network')
            ->addOption('resolve-refs', null, InputOption::VALUE_NONE, 'Also read $ref to https URLs of other documents')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing files')
            ->addOption('diff', null, InputOption::VALUE_NONE, 'Compare the output with the existing files and write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (true === $input->getOption('diff') && true === $input->getOption('force')) {
            $output->writeln('<error>--diff cannot be combined with --force.</error>');

            return Command::INVALID;
        }
        $tags = [];
        foreach ((array) $input->getOption('tag') as $tag) {
            $tags[] = trim(OptionText::of($tag));
        }
        if (in_array('', $tags, true)) {
            $output->writeln('<error>--tag needs a tag name.</error>');

            return Command::INVALID;
        }
        $source = OptionText::of($input->getOption('spec'));
        if ('' === $source) {
            $output->writeln('<error>--spec is required.</error>');

            return Command::INVALID;
        }
        try {
            $spec = (new SpecLoader(allowPrivateNetwork: true === $input->getOption('allow-private-network')))->load($source, true === $input->getOption('resolve-refs'));
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>'.OutputFormatter::escape($exception->getMessage()).'</error>');

            return Command::INVALID;
        }
        UnresolvedRefs::report($output, $spec);
        try {
            $files = (new OpenApiGenerator())->generate($spec, OptionText::of($input->getOption('namespace')), OptionText::of($input->getArgument('name')), $tags);
        } catch (InvalidArgumentException $exception) {
            $output->writeln('<error>'.OutputFormatter::escape($exception->getMessage()).'</error>');

            return Command::INVALID;
        }

        if (true === $input->getOption('diff')) {
            try {
                return DiffReporter::report($files, OptionText::of($input->getOption('output')), $output);
            } catch (MissingPackage $exception) {
                $output->writeln('<error>'.OutputFormatter::escape($exception->getMessage()).'</error>');

                return Command::INVALID;
            }
        }

        return Writer::write($files, OptionText::of($input->getOption('output')), true === $input->getOption('force'), $output, static fn (string $path): string => $path);
    }
}
