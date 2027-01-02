<?php

/**
 * Pipelinq InstallDefaultQuoteTemplate.
 *
 * Installs pipelinq's default quote template (`quote-default`, board
 * zuidwaard/DocOfferte's layout) in filinq's `pipelinq` namespace, so
 * Versturen on a lead has a template on a fresh install.
 *
 * 🔴 AN EXISTING COPY IS NEVER TOUCHED. Once the template is there it belongs
 * to the administrator: whatever they changed in filinq's editor stays,
 * because the step only creates when filinq has no `quote-default` at all. A
 * lookup that fails for any other reason than "not found" creates nothing
 * either, so a flaky filinq never leaves a second copy behind.
 *
 * It is a repair step and not a register fragment because filinq is an
 * optional peer: without filinq the step reports that and writes nothing.
 *
 * It writes the template through OpenRegister as the system, into filinq's
 * `template` schema, as an example set does. filinq's own createTemplate()
 * checks the acting user's rights, and a repair step has no user: on a live
 * install that was refused ("User 'Anonymous' does not have permission to
 * 'create' objects in schema 'Document Template'"). A template without a
 * status counts as published in filinq, so users can pick it at once.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use OCA\Pipelinq\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Installs the default quote template in filinq once.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId finds filinq across its
 *  rename; it holds no state an injected instance could carry.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
class InstallDefaultQuoteTemplate implements IRepairStep {

	/**
	 * The template's slug in filinq's `pipelinq` namespace.
	 *
	 * @var string
	 */
	public const SLUG = 'quote-default';

	/**
	 * filinq's register slug.
	 *
	 * @var string
	 */
	public const FILINQ_REGISTER = 'filinq';

	/**
	 * filinq's template schema slug.
	 *
	 * @var string
	 */
	public const TEMPLATE_SCHEMA = 'template';

	/**
	 * The template source, relative to the app root.
	 *
	 * @var string
	 */
	public const SOURCE = 'lib/Settings/quote-templates/quote-default.json';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager The app manager.
	 * @param ContainerInterface $container  Resolves OpenRegister's object service.
	 * @param LoggerInterface    $logger     Logger.
	 * @param string|null        $source     The template file; the shipped one when null.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?string $source=null,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	#[Override]
	public function getName(): string {
		return 'Install the default quote template in filinq (once; an edited copy is kept)';
	}//end getName()

	/**
	 * Write the template unless filinq is absent or already has it.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	#[Override]
	public function run(IOutput $output): void {
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'filinq') === false) {
			$output->info('filinq is not installed, so no default quote template was installed.');
			return;
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$output->warning('OpenRegister is unavailable, so no default quote template was installed.');
			return;
		}

		$this->install(objectService: $objectService, output: $output);
	}//end run()

	/**
	 * Save the template unless it exists, reporting the outcome.
	 *
	 * @param object  $objectService OpenRegister's ObjectService.
	 * @param IOutput $output        The repair output.
	 *
	 * @return void
	 */
	private function install(object $objectService, IOutput $output): void {
		try {
			if ($this->exists(objectService: $objectService) === true) {
				$output->info('The default quote template is already in filinq; it is kept as it is.');
				return;
			}

			$this->save(objectService: $objectService);
			$output->info('Installed the default quote template in filinq.');
		} catch (Throwable $e) {
			$this->reportFailure(error: $e, output: $output);
		}//end try
	}//end install()

	/**
	 * Write the template into filinq as the system.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 *
	 * @return void
	 */
	private function save(object $objectService): void {
		$target = new ObjectFindTarget(register: self::FILINQ_REGISTER, schema: self::TEMPLATE_SCHEMA);
		$objectService->saveObject(
			object: $this->template(),
			options: new ObjectSaveOptions(target: $target),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * Say the install failed, on the output and in the log.
	 *
	 * @param Throwable $error  What went wrong.
	 * @param IOutput   $output The repair output.
	 *
	 * @return void
	 */
	private function reportFailure(Throwable $error, IOutput $output): void {
		$output->warning('Could not install the default quote template: '.$error->getMessage());
		$this->logger->warning(
			'Pipelinq: installing the default quote template in filinq failed',
			['exception' => $error->getMessage()]
		);
	}//end reportFailure()

	/**
	 * Whether filinq holds a template with this slug in pipelinq's namespace, read as the system.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 *
	 * @return bool True when the template exists.
	 */
	private function exists(object $objectService): bool {
		$rows = $objectService->findAll(
			config: [
				'filters' => [
					'register'  => self::FILINQ_REGISTER,
					'schema'    => self::TEMPLATE_SCHEMA,
					'namespace' => FilinqLetterAdapter::TEMPLATE_NAMESPACE,
					'slug'      => self::SLUG,
				],
				'limit'   => 1,
			],
			_rbac: false,
			_multitenancy: false
		);

		return (is_array($rows) === true && $rows !== []);
	}//end exists()

	/**
	 * The template as filinq stores it, from the shipped source.
	 *
	 * @return array<string, mixed> The template data.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function template(): array {
		$path    = ($this->source ?? dirname(__DIR__, 2).'/'.self::SOURCE);
		$decoded = json_decode((string) file_get_contents($path), true);

		return (array) ($decoded['template'] ?? []);
	}//end template()
}//end class
