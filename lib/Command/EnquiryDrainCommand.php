<?php

/**
 * Pipelinq Enquiry Drain Command
 *
 * `occ pipelinq:enquiry:drain [--apply] [--include-intake-submissions]`:
 * submits every open `enquiry` into the destination of the website form its
 * `source` names, and reports delivered, refused and unmapped (decision 179).
 *
 * @category Command
 * @package  OCA\Pipelinq\Command
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Command;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\HeldObjectDrainInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\WebForm\HeldDrainRequest;
use OCP\IAppConfig;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Drains enquiries (and, on request, legacy intake submissions) into their forms' destinations.
 *
 * WHY READ-ONLY BY DEFAULT. A drain writes objects people then work on and
 * deletes the held ones. The default run reports what would happen and
 * changes nothing; `--apply` writes.
 *
 * Exit code: 0 when nothing is pending after the run (the enquiry schema may
 * then be removed), 1 when anything is still held, refused or unmapped.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
 */
class EnquiryDrainCommand extends Command {

	/**
	 * The legacy intake submission schema, drained only on request.
	 *
	 * @var string
	 */
	private const INTAKE_SUBMISSION_SCHEMA = 'intakeSubmission';

	/**
	 * Constructor.
	 *
	 * @param HeldObjectDrainInterface $drain     The drain.
	 * @param IAppConfig      $appConfig App configuration: register and enquiry schema ids.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly HeldObjectDrainInterface $drain,
		private readonly IAppConfig $appConfig,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * Declare the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
	 */
	#[Override]
	protected function configure(): void {
		$this->setName(name: 'pipelinq:enquiry:drain')
			->setDescription(
				description: 'Submit every open enquiry into the destination its website form names, and report. Read-only unless --apply is given.'
			)
			->addOption(name: 'apply', mode: InputOption::VALUE_NONE, description: 'Submit and delete the delivered enquiries.')
			->addOption(
				name: 'include-intake-submissions',
				mode: InputOption::VALUE_NONE,
				description: 'Also drain legacy intakeSubmission objects, by their source.'
			);

	}//end configure()

	/**
	 * Run the drain and print the report.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int 0 when nothing is pending, 1 otherwise.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-held-website-messages-are-drained-into-the-destination-their-form-names
	 */
	#[Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$register = $this->registerResolver->resolve();
		$enquiry = $this->appConfig->getValueString(AppIdentity::APP_ID, 'enquiry_schema', '');
		if ($register === '') {
			$output->writeln('<error>The pipelinq register is not configured.</error>');
			return 1;
		}

		$sources = self::sources(input: $input, enquiry: $enquiry);
		if ($sources === []) {
			$output->writeln('No enquiry schema is configured on this instance: nothing to drain.');
			return 0;
		}

		$run = ['register' => $register, 'apply' => (bool)$input->getOption('apply'), 'output' => $output];
		return self::pendingExit(output: $output, pending: $this->drainSources(sources: $sources, run: $run));
	}//end execute()

	/**
	 * Drain every source; the enquiries still pending, counting a source that could not be read as one.
	 *
	 * @param array<string, array{0: string, 1: array<string, mixed>}>             $sources The sources by label: schema and open filter.
	 * @param array{register: string, apply: bool, output: OutputInterface} $run     The register, whether to apply, and where to report.
	 *
	 * @return int
	 */
	private function drainSources(array $sources, array $run): int {
		$pending = 0;
		foreach ($sources as $label => [$schema, $openFilter]) {
			$pending += $this->drainSource(source: ['label' => $label, 'schema' => $schema, 'openFilter' => $openFilter], run: $run);
		}

		return $pending;
	}//end drainSources()

	/**
	 * Drain one source and report it; the enquiries still pending, or one when it could not be read.
	 *
	 * @param array{label: string, schema: string, openFilter: array<string, mixed>} $source The source.
	 * @param array{register: string, apply: bool, output: OutputInterface}          $run    The run.
	 *
	 * @return int
	 */
	private function drainSource(array $source, array $run): int {
		try {
			$report = $this->drained(source: $source, run: $run);
		} catch (Throwable $e) {
			$run['output']->writeln(sprintf('<error>%s: could not be read: %s</error>', $source['label'], $e->getMessage()));
			return 1;
		}

		$this->print(run: ['label' => $source['label'], 'report' => $report, 'apply' => $run['apply']], output: $run['output']);
		return $report['pending'];
	}//end drainSource()

	/**
	 * The drain report of one source.
	 *
	 * @param array{label: string, schema: string, openFilter: array<string, mixed>} $source The source.
	 * @param array{register: string, apply: bool, output: OutputInterface}          $run    The run.
	 *
	 * @return array<string, mixed>
	 */
	private function drained(array $source, array $run): array {
		return $this->drain->drain(
			request: new HeldDrainRequest(
				register: $run['register'],
				schema: $source['schema'],
				keyProperty: 'source',
				openFilter: $source['openFilter'],
				apply: $run['apply']
			)
		);
	}//end drained()

	/**
	 * Print what is still pending and answer the exit code: 0 only when nothing is.
	 *
	 * @param OutputInterface $output  Console output.
	 * @param int             $pending What is still held after this run.
	 *
	 * @return int
	 */
	private static function pendingExit(OutputInterface $output, int $pending): int {
		$output->writeln(sprintf('Pending after this run: %d.', $pending));
		if ($pending > 0) {
			return 1;
		}

		return 0;
	}//end pendingExit()

	/**
	 * The held schemas to drain, by label: the open enquiries, then the intake submissions when asked for.
	 *
	 * @param InputInterface $input   Console input.
	 * @param string         $enquiry The enquiry schema, or ''.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>}> Label to schema and open filter.
	 */
	private static function sources(InputInterface $input, string $enquiry): array {
		$sources = [];
		if ($enquiry !== '') {
			$sources['enquiry'] = [$enquiry, ['status' => 'new']];
		}

		if ((bool)$input->getOption('include-intake-submissions') === true) {
			$sources[self::INTAKE_SUBMISSION_SCHEMA] = [self::INTAKE_SUBMISSION_SCHEMA, []];
		}

		return $sources;
	}//end sources()

	/**
	 * Print one schema's report.
	 *
	 * @param array{label: string, report: array<string, mixed>, apply: bool} $run    The held schema, its drain report and whether this run wrote.
	 * @param OutputInterface                                                 $output Console output.
	 *
	 * @return void
	 */
	private function print(array $run, OutputInterface $output): void {
		$output->writeln(self::summaryLine(run: $run));
		$this->printDelivered(rows: $run['report']['delivered'], output: $output);
		$this->printRejected(report: $run['report'], output: $output);
	}//end print()

	/**
	 * The one-line summary of a schema's report.
	 *
	 * @param array{label: string, report: array<string, mixed>, apply: bool} $run The held schema, its drain report and whether this run wrote.
	 *
	 * @return string
	 */
	private static function summaryLine(array $run): string {
		$verb = 'would be delivered';
		if ($run['apply'] === true) {
			$verb = 'delivered';
		}

		$report = $run['report'];
		return sprintf(
			'%s: %d %s, %d refused, %d unmapped.',
			$run['label'],
			count($report['delivered']),
			$verb,
			count($report['refused']),
			count($report['unmapped'])
		);
	}//end summaryLine()

	/**
	 * Print a line per delivered enquiry.
	 *
	 * @param array<int, array<string, mixed>> $rows   The delivered rows.
	 * @param OutputInterface                  $output Console output.
	 *
	 * @return void
	 */
	private function printDelivered(array $rows, OutputInterface $output): void {
		foreach ($rows as $row) {
			$line = sprintf('  delivered %s (%s) into %s %s', $row['id'], $row['key'], $row['destination'], $row['reference']);
			if (isset($row['notRemoved']) === true) {
				$line .= ' (not removed: ' . $row['notRemoved'] . ')';
			}

			$output->writeln(rtrim($line));
		}
	}//end printDelivered()

	/**
	 * Print a line per refused and per unmapped enquiry.
	 *
	 * @param array<string, mixed> $report The drain report.
	 * @param OutputInterface      $output Console output.
	 *
	 * @return void
	 */
	private function printRejected(array $report, OutputInterface $output): void {
		foreach ($report['refused'] as $row) {
			$output->writeln(sprintf('  refused %s: status %d %s', $row['id'], $row['status'], implode(',', $row['codes'])));
		}

		foreach ($report['unmapped'] as $row) {
			$output->writeln(sprintf('  unmapped %s: no published form for source "%s"', $row['id'], $row['key']));
		}
	}//end printRejected()
}//end class
