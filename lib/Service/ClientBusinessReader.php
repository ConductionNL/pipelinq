<?php

/**
 * Pipelinq ClientBusinessReader.
 *
 * What a client does business on, in sentences for the client page's side
 * card (boards PqCustomer "Projecten en facturering" and PqOrganisation
 * "Verkoop, contracten en facturering"): the open leads, the running
 * contracts, the projects in planninq and the invoices in shillinq, with a
 * link to shillinq. Read only and soft: an app that is not there leaves
 * its sentence out.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-detail/spec.md#requirement-the-client-page-says-what-the-client-does-business-on
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTime;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ClientBusinessReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\SerialisedCast;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The client's leads, contracts, projects and invoices as sentences.
 *
 * @spec openspec/specs/client-detail/spec.md#requirement-the-client-page-says-what-the-client-does-business-on
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It reads several schemas through OpenRegister
 * and now asks the register resolver too; each collaborator is a single seam.
 */
class ClientBusinessReader implements ClientBusinessReaderInterface {
	use SerialisedCast;

	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	private const OPEN_INVOICE_STATES = ['draft', 'sent', 'overdue', 'partially_paid'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig            $appConfig    The app configuration.
	 * @param ContainerInterface    $container    The container, for OpenRegister.
	 * @param ShillinqInvoiceReader $invoices     The invoices in shillinq.
	 * @param IL10N                 $l10n         The translator.
	 * @param IURLGenerator         $urlGenerator The URL generator.
	 * @param LoggerInterface       $logger       The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly ShillinqInvoiceReader $invoices,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urlGenerator,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The sentences for one client.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return array<string, mixed> `status`, and on 200 `leadsLine`, `contractsLine`, `projectsLine`, `invoicesLine` and `shillinqUrl`.
	 *
	 * @spec openspec/specs/client-detail/spec.md#requirement-the-client-page-says-what-the-client-does-business-on
	 */
	#[Override]
	public function businessOf(string $clientId): array {
		$client = $this->client(clientId: $clientId);
		if (isset($client['status']) === true) {
			return $client;
		}

		return ['status' => 200] + $this->lines(client: $client, clientId: $clientId);
	}//end businessOf()

	/**
	 * The five summary values of a found client.
	 *
	 * @param array<string, mixed> $client   The client object.
	 * @param string               $clientId The client id.
	 *
	 * @return array<string, string> The lines and the Shillinq link.
	 */
	private function lines(array $client, string $clientId): array {
		$pipeline = $this->pipelineLines(register: $this->registerResolver->resolve(), clientId: $clientId);
		$projects = $this->rows(location: new RegisterSchema(register: 'planninq', schema: 'project'), filters: ['client' => $clientId]);

		return $pipeline + [
			'projectsLine'  => $this->projectsLine(projects: $projects),
			'invoicesLine'  => $this->invoicesLine(
				customerRef: (string)($client['shillinqOrganisationRef'] ?? ''),
				person: (($client['type'] ?? '') === 'person')
			),
			'shillinqUrl'   => $this->shillinqUrl(),
		];
	}//end lines()

	/**
	 * The open-leads and contracts lines of a client, read from pipelinq's own register.
	 *
	 * @param string $register The pipelinq register.
	 * @param string $clientId The client id.
	 *
	 * @return array{leadsLine: string, contractsLine: string} The two lines.
	 */
	private function pipelineLines(string $register, string $clientId): array {
		$leads = $this->rows(
			location: new RegisterSchema(register: $register, schema: $this->schema(key: 'lead_schema', default: 'lead')),
			filters: ['client' => $clientId, 'status' => 'open']
		);
		$contracts = $this->rows(
			location: new RegisterSchema(register: $register, schema: $this->schema(key: 'contract_schema', default: 'salesContract')),
			filters: ['clientRef' => $clientId]
		);

		return [
			'leadsLine'     => $this->leadsLine(leads: $leads),
			'contractsLine' => $this->contractsLine(contracts: $contracts),
		];
	}//end pipelineLines()

	/**
	 * "1 open lead: evenementenpakket, € 12.500", the largest first.
	 *
	 * @param array<int, array<string, mixed>> $leads The open leads.
	 *
	 * @return string The sentence, or '' without open leads.
	 */
	private function leadsLine(array $leads): string {
		if ($leads === []) {
			return '';
		}

		usort($leads, fn (array $left, array $right): int => ((float)($right['value'] ?? 0) <=> (float)($left['value'] ?? 0)));
		$largest = $leads[0];

		return $this->l10n->n(
			'%n open lead: %s, %s',
			'%n open leads, the largest: %s, %s',
			count($leads),
			[(string)($largest['title'] ?? ''), $this->money(amount: (float)($largest['value'] ?? 0))]
		);
	}//end leadsLine()

	/**
	 * "Huurovereenkomst zaal, renews 1 Jan 2027" for each running contract.
	 *
	 * @param array<int, array<string, mixed>> $contracts The client's contracts.
	 *
	 * @return string The sentences, or ''.
	 */
	private function contractsLine(array $contracts): string {
		$lines = [];
		foreach ($contracts as $contract) {
			if (in_array(($contract['status'] ?? ''), ['active', 'expiring'], true) === false) {
				continue;
			}

			$end = (string)($contract['endDate'] ?? '');
			if ($end === '') {
				$lines[] = (string)($contract['title'] ?? '');
				continue;
			}

			$date = (string)$this->l10n->l('date', new DateTime($end), ['width' => 'medium']);
			$text = $this->l10n->t('%s, ends %s', [(string)($contract['title'] ?? ''), $date]);
			if (($contract['autoRenew'] ?? false) === true) {
				$text = $this->l10n->t('%s, renews %s', [(string)($contract['title'] ?? ''), $date]);
			}

			$lines[] = $text;
		}//end foreach

		return implode('. ', array_filter($lines));
	}//end contractsLine()

	/**
	 * "1 project: straatfeest Parkstraat 2026, planned."
	 *
	 * @param array<int, array<string, mixed>> $projects The client's projects.
	 *
	 * @return string The sentence.
	 */
	private function projectsLine(array $projects): string {
		if ($projects === []) {
			return $this->l10n->t('No projects.');
		}

		$first  = $projects[0];
		$labels = [
			'planned'   => $this->l10n->t('planned'),
			'active'    => $this->l10n->t('active'),
			'on_hold'   => $this->l10n->t('on hold'),
			'completed' => $this->l10n->t('completed'),
			'cancelled' => $this->l10n->t('cancelled'),
		];
		$status = (string)($first['status'] ?? '');

		return $this->l10n->n(
			'%n project: %s, %s.',
			'%n projects, the first: %s, %s.',
			count($projects),
			[(string)($first['title'] ?? ''), ($labels[$status] ?? $status)]
		);
	}//end projectsLine()

	/**
	 * "No invoices for this resident." or "2 invoices, 1 open.", counting the
	 * invoices the reader may see; '' without shillinq or without the right
	 * to read its invoices.
	 *
	 * @param string $customerRef The client's customer in shillinq.
	 * @param bool   $person      Whether the client is a resident.
	 *
	 * @return string The sentence.
	 */
	private function invoicesLine(string $customerRef, bool $person): string {
		$reader = $this->invoices->withCallerRights();
		if ($reader->isAvailable() === false || $reader->callerMayRead() === false) {
			return '';
		}

		$invoices = [];
		if ($customerRef !== '') {
			$invoices = $reader->invoicesFor(customerRef: $customerRef);
		}

		if ($invoices === []) {
			if ($person === true) {
				return $this->l10n->t('No invoices for this resident.');
			}

			return $this->l10n->t('No invoices for this organisation.');
		}

		$open = count(
			array_filter(
				$invoices,
				fn (array $invoice): bool => in_array(($invoice['lifecycleState'] ?? ''), self::OPEN_INVOICE_STATES, true)
			)
		);

		return $this->l10n->n('%n invoice, %s open.', '%n invoices, %s open.', count($invoices), [(string)$open]);
	}//end invoicesLine()

	/**
	 * Where shillinq opens, or '' without it.
	 *
	 * @return string The URL.
	 */
	private function shillinqUrl(): string {
		if ($this->invoices->isAvailable() === false) {
			return '';
		}

		return $this->urlGenerator->getAbsoluteURL('/index.php/apps/shillinq/');
	}//end shillinqUrl()

	/**
	 * An amount in euro, as the user's locale writes it.
	 *
	 * @param float $amount The amount.
	 *
	 * @return string The text.
	 */
	private function money(float $amount): string {
		return '€ '.number_format($amount, 0, ',', '.');
	}//end money()

	/**
	 * The schema configured under a key.
	 *
	 * @param string $key     The app config key.
	 * @param string $default The slug when none is configured.
	 *
	 * @return string The schema.
	 */
	private function schema(string $key, string $default): string {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		if ($schema === '') {
			return $default;
		}

		return $schema;
	}//end schema()

	/**
	 * The rows of a schema that match the filters, as the reader may see them.
	 *
	 * @param RegisterSchema       $location The register and schema.
	 * @param array<string, mixed> $filters  The filters.
	 *
	 * @return array<int, array<string, mixed>> The rows; [] when the read fails.
	 */
	private function rows(RegisterSchema $location, array $filters): array {
		if ($location->register === '') {
			return [];
		}

		try {
			$found = $this->container->get(self::OBJECT_SERVICE)->findAll(
				config: [
					'filters' => array_merge(['register' => $location->register, 'schema' => $location->schema], $filters),
					'limit' => 50,
				]
			);
		} catch (Throwable $e) {
			$this->logger->info('ClientBusinessReader: no rows', ['schema' => $location->schema, 'exception' => $e->getMessage()]);
			return [];
		}

		return array_map(fn (mixed $row): array => $this->asArray(object: $row), (array)$found);
	}//end rows()

	/**
	 * The client, or the refusal to read it.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return array<string, mixed> The client, or `status` and `message`.
	 */
	private function client(string $clientId): array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($clientId === '' || $register === '' || $schema === '') {
			return ['status' => 400, 'message' => 'Missing client'];
		}

		return $this->readClient(clientId: $clientId, location: new RegisterSchema(register: $register, schema: $schema));
	}//end client()

	/**
	 * Read the client under the caller's access, or the refusal.
	 *
	 * @param string         $clientId The client UUID.
	 * @param RegisterSchema $location The register and client schema ids.
	 *
	 * @return array<string, mixed> The client, or `status` and `message`.
	 */
	private function readClient(string $clientId, RegisterSchema $location): array {
		try {
			$object = $this->container->get(self::OBJECT_SERVICE)->find(
				id: $clientId,
				options: new ObjectFindOptions(register: $location->register, schema: $location->schema)
			);
		} catch (NotAuthorizedException $e) {
			return ['status' => 403, 'message' => 'Forbidden'];
		} catch (Throwable $e) {
			$this->logger->warning('ClientBusinessReader: reading the client failed', ['clientId' => $clientId, 'exception' => $e->getMessage()]);
			return ['status' => 404, 'message' => 'Client not found'];
		}

		if ($object === null) {
			return ['status' => 404, 'message' => 'Client not found'];
		}

		return $this->asArray(object: $object);
	}//end readClient()
}//end class
