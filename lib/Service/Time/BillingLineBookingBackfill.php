<?php

/**
 * Pipelinq BillingLineBookingBackfill.
 *
 * Gives every billing line that names no humaniq booking one: humaniq books
 * the line's hours (HumaniqBookingRequest) and the line's `timeEntry` is
 * pointed at the entry humaniq answers with. The line keeps its own hours,
 * date, user and description (decision 28 Nov 2026, option a): removing them
 * is a later change, once this has run on every install.
 *
 * Idempotent twice over: a line that names a booking is left alone, and
 * humaniq books once per line, so a run that stopped half way books nothing
 * twice when it runs again. A line humaniq refuses (no employee for its user,
 * no hours) keeps its own hours and is tried again on the next run.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Time
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Time;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\ObjectPageReader;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Points billing lines at the humaniq booking of their hours.
 *
 * @spec openspec/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */
class BillingLineBookingBackfill {
	use PayloadToArray;

	/**
	 * The register the billing lines live in.
	 *
	 * @var string
	 */
	public const REGISTER = 'pipelinq';

	/**
	 * The schema of a billing line.
	 *
	 * @var string
	 */
	public const SCHEMA = 'billingTimeEntry';

	/**
	 * Never read more lines than this in one run; the next run takes the rest.
	 *
	 * @var int
	 */
	private const MAX_LINES = 5000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface    $container Reaches OpenRegister's ObjectService.
	 * @param IAppManager           $apps      Whether OpenRegister is installed.
	 * @param HumaniqBookingRequest $bookings  Asks humaniq for a line's booking.
	 * @param LoggerInterface       $logger    Logger.
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppManager $apps,
		private HumaniqBookingRequest $bookings,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Book every billing line that names no booking yet.
	 *
	 * @return array{status: string, booked: int, skipped: int, refused: int, failed: int}
	 *         `status` is `done`, `no-humaniq`, `no-openregister` or `read-failed`; the
	 *         counts say what happened to each line.
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function run(): array {
		if ($this->bookings->isAvailable() === false) {
			return $this->outcome(status: 'no-humaniq');
		}

		$objects = $this->objectService();
		if ($objects === null) {
			return $this->outcome(status: 'no-openregister');
		}

		$rows = $this->readLines(objects: $objects);
		if ($rows === null) {
			return $this->outcome(status: 'read-failed');
		}

		return $this->bookAll(objects: $objects, rows: $rows);
	}//end run()

	/**
	 * A run result with every counter at zero.
	 *
	 * @param string $status How the run ended.
	 *
	 * @return array{status: string, booked: int, skipped: int, refused: int, failed: int} The result.
	 */
	private function outcome(string $status): array {
		return ['status' => $status, 'booked' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0];
	}//end outcome()

	/**
	 * Read the billing lines, or null when the read failed.
	 *
	 * @param object $objects OpenRegister's object service.
	 *
	 * @return iterable<mixed>|null The rows.
	 */
	private function readLines(object $objects): ?iterable {
		$reader = new ObjectPageReader(objectService: $objects, withRights: false);
		$reader->maxRows = self::MAX_LINES;
		$rows = $reader->readAll(filters: ['register' => self::REGISTER, 'schema' => self::SCHEMA]);
		if ($reader->failure !== null) {
			$this->logger->info('BillingLineBookingBackfill: the billing lines could not be read', ['exception' => $reader->failure->getMessage()]);
			return null;
		}

		return $rows;
	}//end readLines()

	/**
	 * Book every line and count the outcomes.
	 *
	 * @param object          $objects OpenRegister's object service.
	 * @param iterable<mixed> $rows    The billing-line rows.
	 *
	 * @return array{status: string, booked: int, skipped: int, refused: int, failed: int} The result.
	 */
	private function bookAll(object $objects, iterable $rows): array {
		$result = $this->outcome(status: 'done');
		foreach ($rows as $row) {
			$outcome = $this->book(objects: $objects, line: $this->lineOf(row: $row));
			$result[$outcome] = ($result[$outcome] + 1);
		}

		return $result;
	}//end bookAll()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not there.
	 *
	 * @return object|null The service.
	 */
	private function objectService(): ?object {
		if ($this->apps->isInstalled('openregister') === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return null;
		}
	}//end objectService()

	/**
	 * Book one line, unless it names a booking already.
	 *
	 * @param object                                             $objects OpenRegister's object service.
	 * @param array{id: string, data: array<string, mixed>}|null $line    The line.
	 *
	 * @return 'booked'|'skipped'|'refused'|'failed' What happened to the line.
	 */
	private function book(object $objects, ?array $line): string {
		if ($line === null || trim((string)($line['data']['timeEntry'] ?? '')) !== '') {
			return 'skipped';
		}

		$booking = $this->bookings->bookingFor(lineId: $line['id'], line: $line['data']);
		if ($booking['status'] === 'refused') {
			$this->logger->info('BillingLineBookingBackfill: humaniq did not book a line', ['line' => $line['id'], 'reason' => $booking['reason']]);
			return 'refused';
		}

		if ($booking['status'] !== 'booked') {
			return 'failed';
		}

		$line['data']['timeEntry'] = $booking['entryId'];
		return $this->save(objects: $objects, line: $line);
	}//end book()

	/**
	 * Save the line with its booking.
	 *
	 * @param object                                        $objects OpenRegister's object service.
	 * @param array{id: string, data: array<string, mixed>} $line    The line.
	 *
	 * @return 'booked'|'failed' Whether it was saved.
	 */
	private function save(object $objects, array $line): string {
		try {
			$objects->saveObject(
				object: $line['data'],
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: $line['id']
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BillingLineBookingBackfill: a line could not be pointed at its booking',
				['line' => $line['id'], 'exception' => $e->getMessage()]
			);
			return 'failed';
		}

		return 'booked';
	}//end save()

	/**
	 * A line's id and its own data, without metadata.
	 *
	 * @param mixed $row An OpenRegister entity or a plain row.
	 *
	 * @return array{id: string, data: array<string, mixed>}|null The line, or null without an id.
	 */
	private function lineOf(mixed $row): ?array {
		$data = $this->toArray(value: $row);
		$self = (array)($data['@self'] ?? []);
		$id = trim((string)($self['id'] ?? ($data['uuid'] ?? ($data['id'] ?? ''))));
		unset($data['@self'], $data['id'], $data['uuid']);
		if ($id === '') {
			return null;
		}

		return ['id' => $id, 'data' => $data];
	}//end lineOf()
}//end class
