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
use KonradMichalik\Outbound\Contract\{ClientReader, ContractComparator, FindingReport, IgnoreFilter, ReportFormat, Severity};
use KonradMichalik\Outbound\Exception\InvalidDefinition;
use KonradMichalik\Outbound\Metadata\Registry;
use KonradMichalik\Outbound\Spec\{SpecLoader, SpecReader};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * SpecCheckCommand.
 *
 *     outbound:spec:check petstore --spec=openapi.yaml --fail-on=warning
 *
 * @internal
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SpecCheckCommand extends Command
{
    public function __construct(
        private readonly Registry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            Compares the interfaces of one connection with an OpenAPI 3 document and reports where
            they drift apart: operations the spec dropped or deprecated, parameters, request bodies,
            responses, DTO properties and enum values. Each finding is breaking (calls or the
            mapping fail), a warning (probably unintended) or info.

              <info>%command.full_name% petstore --spec=openapi.yaml</info>
              <info>%command.full_name% petstore --spec=openapi.yaml --fail-on=warning --format=json</info>
              <info>%command.full_name% petstore --spec=openapi.yaml --format=github</info>
              <info>%command.full_name% petstore --spec=openapi.yaml --show-ignored</info>
              <info>%command.full_name% petstore --spec=https://example.com/openapi.json</info>

            Exit code 0: no finding at or above --fail-on. 1: at least one, or a #[SpecIgnore] that covers nothing any more. 2: the call itself
            failed (unknown connection, unreadable spec, invalid option).
            HELP);
        $this->addArgument('connection', InputArgument::REQUIRED, 'Name of the connection to check')
            ->addOption('spec', null, InputOption::VALUE_REQUIRED, 'OpenAPI 3 document, a JSON or YAML file or an https URL')
            ->addOption('fail-on', null, InputOption::VALUE_REQUIRED, 'Lowest severity that fails the run: breaking, warning or info', Severity::Breaking->value)
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Report format: text, json, github (workflow annotations) or checkstyle (XML)', ReportFormat::Text->value)
            ->addOption('show-ignored', null, InputOption::VALUE_NONE, 'List the ignored findings with their reasons in the text and json formats')
            ->addOption('allow-private-network', null, InputOption::VALUE_NONE, 'Allow --spec to be downloaded from a private network')
            ->addOption('resolve-refs', null, InputOption::VALUE_NONE, 'Also read $ref to https URLs of other documents')
            ->addOption('server', null, InputOption::VALUE_REQUIRED, 'Index of the spec server whose path is the base path', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failOn = Severity::tryFrom(OptionText::of($input->getOption('fail-on')));
        $format = ReportFormat::tryFrom(OptionText::of($input->getOption('format')));
        $server = OptionText::of($input->getOption('server'));
        $source = OptionText::of($input->getOption('spec'));
        if (null === $failOn || null === $format || 1 !== preg_match('/^\d+$/D', $server) || '' === $source) {
            return $this->fail($output, 'Give --spec, --fail-on as breaking, warning or info, --format as text, json, github or checkstyle and --server as a number.');
        }

        $connection = OptionText::of($input->getArgument('connection'));
        try {
            $document = (new SpecLoader(allowPrivateNetwork: true === $input->getOption('allow-private-network')))->load($source, true === $input->getOption('resolve-refs'));
            UnresolvedRefs::report($output, $document);
            $spec = (new SpecReader())->read($document);
            $client = (new ClientReader())->read($this->registry, $connection);
            $result = IgnoreFilter::apply((new ContractComparator())->compare($client, $spec, (int) $server), $client->ignores);
            $findings = [...$result['active'], ...$result['stale']];
        } catch (InvalidArgumentException|InvalidDefinition $exception) {
            return $this->fail($output, $exception->getMessage());
        }

        $output->writeln(FindingReport::render($findings, $connection, SpecLoader::shown($source), $format, getcwd() ?: null, $result['ignored'], true === $input->getOption('show-ignored')), OutputInterface::OUTPUT_RAW);
        // A stale ignore fails the run whatever --fail-on says, otherwise nobody would ever clean it up.
        if ([] !== $result['stale']) {
            return Command::FAILURE;
        }
        foreach ($findings as $finding) {
            if ($finding->severity->reaches($failOn)) {
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    private function fail(OutputInterface $output, string $message): int
    {
        $output->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($message)));

        return Command::INVALID;
    }
}
