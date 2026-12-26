<?php

/**
 * Pipelinq BerichtenboxAdminController.
 *
 * Admin-only operational endpoints for the Berichtenbox bridge:
 * retry a failed message + read aggregate delivery stats. Both routes
 * are admin-gated by Nextcloud's framework default — no NoAdminRequired
 * attribute is present — per [[nc-security-defaults]]; SecurityMiddleware
 * enforces it. Each method declares that posture in its own docblock.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\OptionalPayloadToArray;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Admin endpoints for Berichtenbox ops.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class BerichtenboxAdminController extends Controller {
	use OptionalPayloadToArray;

	/**
	 * Rows read per stats page.
	 *
	 * @var int
	 */
	private const STATS_PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param IAppConfig $appConfig App config.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		IRequest $request,
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/admin/berichtenbox/message/{id}/retry — re-queue a failed
	 * message for immediate dispatch.
	 *
	 * @param string $id BerichtenboxMessage uuid.
	 *
	 * @auth admin-only Re-dispatches a citizen message on any tenant's behalf; restricted to server administrators by the framework default.
	 *
	 * @return JSONResponse
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function retry(string $id): JSONResponse {
		$data = $this->messageData(id: $id);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		$failure = $this->requeue(data: $data, id: $id);
		if ($failure !== null) {
			return $failure;
		}

		return new JSONResponse(['ok' => true, 'id' => $id, 'status' => 'queued']);
	}//end retry()

	/**
	 * The stored message as an array, or the response that says why it cannot be read.
	 *
	 * @param string $id BerichtenboxMessage uuid.
	 *
	 * @return array<string, mixed>|JSONResponse The message, or a 404 or 500 response.
	 */
	private function messageData(string $id): array|JSONResponse {
		try {
			$message = $this->getObjectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $this->messageRegister(), schema: $this->messageSchema())
			);
		} catch (Throwable $e) {
			return $this->failure(error: 'Message not found: ' . $e->getMessage(), status: Http::STATUS_NOT_FOUND);
		}

		if ($message === null) {
			return $this->failure(error: 'Message not found', status: Http::STATUS_NOT_FOUND);
		}

		return ($this->toArray(object: $message) ?? $this->failure(error: 'Unreadable message', status: Http::STATUS_INTERNAL_SERVER_ERROR));
	}//end messageData()

	/**
	 * Reset retryCount, clear nextRetryAt and flip the message back to queued.
	 *
	 * @param array<string, mixed> $data The stored message.
	 * @param string               $id   BerichtenboxMessage uuid.
	 *
	 * @return JSONResponse|null The failure response, or null once it is saved.
	 */
	private function requeue(array $data, string $id): ?JSONResponse {
		$data['retryCount'] = 0;
		$data['nextRetryAt'] = '';
		$data['deliveryStatus'] = 'queued';
		try {
			$target = new ObjectFindTarget(register: $this->messageRegister(), schema: $this->messageSchema());
			$this->getObjectService()->saveObject(object: $data, options: new ObjectSaveOptions(target: $target, uuid: ($data['uuid'] ?? $id)));
		} catch (Throwable $e) {
			return $this->failure(error: 'Save failed: ' . $e->getMessage(), status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end requeue()

	/**
	 * An error response.
	 *
	 * @param string $error  The message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse The response.
	 */
	private function failure(string $error, int $status): JSONResponse {
		return new JSONResponse(['error' => $error], $status);
	}//end failure()

	/**
	 * The configured register of the Berichtenbox messages.
	 *
	 * @return string The register.
	 *
	 * @throws RuntimeException When no register is configured (fails closed, callers answer 404).
	 */
	private function messageRegister(): string {
		$value = $this->registerResolver->resolve();
		if ($value === '') {
			throw new RuntimeException('The Berichtenbox message register is not configured');
		}

		return $value;
	}//end messageRegister()

	/**
	 * The configured schema of the Berichtenbox messages.
	 *
	 * @return string The schema.
	 *
	 * @throws RuntimeException When no schema is configured (fails closed, callers answer 404).
	 */
	private function messageSchema(): string {
		$value = $this->appConfig->getValueString(AppIdentity::APP_ID, 'berichtenboxMessage_schema', '');
		if ($value === '') {
			throw new RuntimeException('The Berichtenbox message schema is not configured');
		}

		return $value;
	}//end messageSchema()

	/**
	 * GET /api/admin/berichtenbox/stats — aggregate delivery counts.
	 *
	 * @auth admin-only Exposes cross-tenant delivery totals for the whole instance; restricted to server administrators by the framework default.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/berichtenbox-admin-stats-pagination-and-tests/specs/berichtenbox-integration/spec.md
	 */
	public function stats(): JSONResponse {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'berichtenboxMessage_schema', '');
		$counters = [
			'queued' => 0,
			'sent' => 0,
			'read' => 0,
			'fallback-emailed' => 0,
			'failed' => 0,
			'opted-out' => 0,
		];
		if ($register === '' || $schema === '') {
			return new JSONResponse(['counters' => $counters, 'unread' => 0]);
		}

		try {
			$result = $this->tallyPaged(filters: ['register' => $register, 'schema' => $schema], counters: $counters);
		} catch (Throwable $e) {
			return new JSONResponse(
				['error' => 'Stats query failed: ' . $e->getMessage()],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}

		return new JSONResponse($result);
	}//end stats()

	/**
	 * Tally the messages page by page, so no more than one page of rows is
	 * loaded at a time.
	 *
	 * Each read carries an explicit limit; the walk stops at the first page
	 * holding fewer rows than the limit.
	 *
	 * @param array{register: string, schema: string} $filters  Register and message schema ids.
	 * @param array                                   $counters Zero-initialised counter map.
	 *
	 * @return array{counters: array, unread: int}
	 *
	 * @spec openspec/changes/berichtenbox-admin-stats-pagination-and-tests/specs/berichtenbox-integration/spec.md
	 */
	private function tallyPaged(array $filters, array $counters): array {
		$result = ['counters' => $counters, 'unread' => 0];
		$offset = 0;
		do {
			$rows = $this->getObjectService()->findAll(
				config: [
					'filters' => $filters,
					'limit' => self::STATS_PAGE_SIZE,
					'offset' => $offset,
				]
			);
			$result = $this->tally(rows: $rows, totals: $result);
			$offset += self::STATS_PAGE_SIZE;
			$fullPage = count($rows) === self::STATS_PAGE_SIZE;
		} while ($fullPage === true);

		return $result;
	}//end tallyPaged()

	/**
	 * Fold one page of OR rows into the delivery counters and the unread total.
	 *
	 * A message is unread when it was sent and carries no readAt.
	 *
	 * @param iterable                            $rows   OR result rows.
	 * @param array{counters: array, unread: int} $totals Counter map and unread total so far.
	 *
	 * @return array{counters: array, unread: int} The totals including this page.
	 *
	 * @spec openspec/changes/berichtenbox-admin-stats-pagination-and-tests/specs/berichtenbox-integration/spec.md
	 */
	private function tally(iterable $rows, array $totals): array {
		['counters' => $counters, 'unread' => $unread] = $totals;
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			if ($data === null) {
				continue;
			}

			$status = (string)($data['deliveryStatus'] ?? '');
			if (isset($counters[$status]) === true) {
				$counters[$status]++;
			}

			if ($status === 'sent' && ($data['readAt'] ?? '') === '') {
				$unread++;
			}
		}

		return ['counters' => $counters, 'unread' => $unread];
	}//end tally()

	/**
	 * Resolve OR service.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		return $this->objectService;
	}//end getObjectService()
}//end class
