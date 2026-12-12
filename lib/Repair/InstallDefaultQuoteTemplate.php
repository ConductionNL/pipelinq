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
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCA\Pipelinq\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Installs the default quote template in filinq once.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId resolves filinq's services
 *  across its rename; it holds no state an injected instance could carry.
 *
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
class InstallDefaultQuoteTemplate implements IRepairStep {

	/**
	 * The template's slug in filinq's `pipelinq` namespace.
	 *
	 * @var string
	 */
	public const SLUG = 'quote-default';

	/**
	 * The template source, relative to the app root.
	 *
	 * @var string
	 */
	public const SOURCE = 'lib/Settings/quote-templates/quote-default.json';

	/**
	 * Constructor.
	 *
	 * @param IAppManager          $appManager The app manager.
	 * @param ContainerInterface   $container  Resolves filinq's services.
	 * @param LoggerInterface      $logger     Logger.
	 * @param SystemServiceAccount $account    The account the writes run as when nobody is signed in.
	 * @param string|null          $source     The template file; the shipped one when null.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly SystemServiceAccount $account,
		private readonly ?string $source=null,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function getName(): string {
		return 'Install the default quote template in filinq (once; an edited copy is kept)';
	}//end getName()

	/**
	 * Create and publish the template unless filinq is absent or already has it.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function run(IOutput $output): void {
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'filinq') === false) {
			$output->info('filinq is not installed, so no default quote template was installed.');
			return;
		}

		$templates = FleetAppId::getService(container: $this->container, canonical: 'filinq', relative: 'Service\TemplateService');
		$resolver  = FleetAppId::getService(container: $this->container, canonical: 'filinq', relative: 'Service\TemplateSlugResolver');
		if ($templates === null || $resolver === null) {
			$output->warning('filinq\'s template services are unavailable, so no default quote template was installed.');
			return;
		}

		try {
			// `occ app:enable` and `occ upgrade` run without a user: OpenRegister
			// refuses filinq's write for Anonymous, so it runs as pipelinq's system account.
			$installed = $this->account->runAsCurrentOrSystem(
				operation: function () use ($templates, $resolver): bool {
					if ($this->exists(resolver: $resolver) === true) {
						return false;
					}

					$created = (array) $templates->createTemplate($this->template());
					$id      = (string) ($created['id'] ?? ($created['uuid'] ?? ($created['@self']['id'] ?? '')));
					if ($id !== '') {
						$templates->publishTemplate($id);
					}

					return true;
				}
			);

			if ($installed === false) {
				$output->info('The default quote template is already in filinq; it is kept as it is.');
				return;
			}

			$output->info('Installed the default quote template in filinq.');
		} catch (Throwable $e) {
			$output->warning('Could not install the default quote template: '.$e->getMessage());
			$this->logger->warning(
				'Pipelinq: installing the default quote template in filinq failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end run()

	/**
	 * Whether filinq has the template; a lookup error other than not-found is rethrown.
	 *
	 * @param object $resolver filinq's TemplateSlugResolver.
	 *
	 * @return bool True when the template exists.
	 *
	 * @throws Throwable When the lookup fails for another reason than not-found.
	 */
	private function exists(object $resolver): bool {
		try {
			$resolver->resolve(FilinqLetterAdapter::TEMPLATE_NAMESPACE, self::SLUG);
		} catch (Throwable $e) {
			if ((int) $e->getCode() === 404) {
				return false;
			}

			throw $e;
		}

		return true;
	}//end exists()

	/**
	 * The template as filinq creates it, from the shipped source.
	 *
	 * @return array<string, mixed> The template data.
	 *
	 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
	 */
	public function template(): array {
		$path    = ($this->source ?? dirname(__DIR__, 2).'/'.self::SOURCE);
		$decoded = json_decode((string) file_get_contents($path), true);

		return (array) ($decoded['template'] ?? []);
	}//end template()
}//end class
