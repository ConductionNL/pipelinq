<?php

/**
 * Pipelinq OpenDealsController.
 *
 * The open deals of one contact or client: how many, and their total value.
 * The contact page shows them as one KPI, the value in the reporting
 * currency with the count beside it. It used to show "Open deals" twice,
 * once as a count and once as an unformatted amount (pipelinq review E2).
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Counts and sums the open deals of a contact or client.
 *
 * @spec openspec/specs/client-management/spec.md
 */
class OpenDealsController extends Controller {
	use SerialisedToArray;


	/**
	 * The lead field per party kind, and the app-config key of its schema.
	 *
	 * @var array<string, string>
	 */
	private const PARTIES = [
		'contact' => 'contact_schema',
		'client' => 'client_schema',
	];

	/**
	 * Upper bound on open deals read for one party.
	 *
	 * @var int
	 */
	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request       The request.
	 * @param IAppConfig             $appConfig     Source of the register and schema ids.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IUserSession           $userSession   The signed-in user.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		IRequest $request,
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly IUserSession $userSession,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/analytics/open-deals?contact={id} or ?client={id}.
	 *
	 * Everything is read under the user's own OpenRegister RBAC: a party they
	 * cannot read answers 404, and only the deals they may see are counted.
	 *
	 * @return JSONResponse `{openDealCount, openDealValue}` or an error.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		[$field, $partyId] = $this->party();
		$target = $this->leadTarget(field: $field);
		if ($target === null) {
			return new JSONResponse(['error' => 'Name one contact or client'], Http::STATUS_BAD_REQUEST);
		}

		return $this->openDealsFor(party: [$field, $partyId], target: $target);
	}//end index()

	/**
	 * The register and lead schema, or null when no party is named or either is unset.
	 *
	 * @param string $field The party field ('' when no party is named).
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function leadTarget(string $field): array|null {
		$register = $this->registerResolver->resolve();
		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($field === '' || $register === '' || $leadSchema === '') {
			return null;
		}

		return [$register, $leadSchema];
	}//end leadTarget()

	/**
	 * The open-deal summary of a party the caller may read.
	 *
	 * @param array{0: string, 1: string} $party  The party field and the party's id.
	 * @param array{0: string, 1: string} $target The register id and the lead schema id.
	 *
	 * @return JSONResponse `{openDealCount, openDealValue}` or an error.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function openDealsFor(array $party, array $target): JSONResponse {
		[$field, $partyId] = $party;
		[$register, $leadSchema] = $target;
		$partySchema = $this->appConfig->getValueString(AppIdentity::APP_ID, self::PARTIES[$field], '');
		if ($this->canRead(id: $partyId, where: ['register' => $register, 'schema' => $partySchema]) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			$rows = $this->objectService->findAll(
				config: ['filters' => ['register' => $register, 'schema' => $leadSchema, $field => $partyId, 'status' => 'open'], 'limit' => self::LIMIT]
			);
		} catch (Throwable) {
			return new JSONResponse(['error' => 'Deals unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($this->summarise(rows: $rows, party: $party));
	}//end openDealsFor()

	/**
	 * Count and sum the open deals of the party.
	 *
	 * Each row is checked again rather than trusted to match the query.
	 *
	 * @param iterable<mixed>             $rows  The rows OpenRegister returned.
	 * @param array{0: string, 1: string} $party The lead field naming the party, and the party id.
	 *
	 * @return array{openDealCount: int, openDealValue: float}
	 */
	private function summarise(iterable $rows, array $party): array {
		[$field, $partyId] = $party;
		$count = 0;
		$value = 0.0;
		foreach ($rows as $row) {
			$data = $this->toArray(value: $row);
			if (($data['status'] ?? '') !== 'open' || (string)($data[$field] ?? '') !== $partyId) {
				continue;
			}

			$count++;
			$value += (float)($data['value'] ?? 0);
		}

		return ['openDealCount' => $count, 'openDealValue' => round($value, 2)];
	}//end summarise()

	/**
	 * The party the request names: its lead field and id.
	 *
	 * @return array{0: string, 1: string} The field and id, or ['', ''] when none or both are named.
	 */
	private function party(): array {
		$named = [];
		foreach (array_keys(self::PARTIES) as $field) {
			$id = trim((string)$this->request->getParam($field, ''));
			if ($id !== '') {
				$named[] = [$field, $id];
			}
		}

		if (count($named) !== 1) {
			return ['', ''];
		}

		return $named[0];
	}//end party()

	/**
	 * Whether the user may read the party, under their RBAC.
	 *
	 * @param string                                  $id    The party id.
	 * @param array{register: string, schema: string} $where The register id and the party schema id.
	 *
	 * @return bool True when it exists and is readable.
	 */
	private function canRead(string $id, array $where): bool {
		if ($where['schema'] === '') {
			return false;
		}

		try {
			return $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $where['register'], schema: $where['schema'], audit: false)
			) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end canRead()
}//end class
