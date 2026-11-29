<?php

/**
 * Pipelinq HumaniqBookingRequest.
 *
 * Asks humaniq to book the hours of one billing line as a humaniq TimeEntry,
 * through humaniq's typed command `TimeEntryRequestedEvent` (ADR-041). The
 * hours live in humaniq's register and pipelinq never writes it (ADR-022,
 * ADR-066): humaniq stores the entry, or answers with the one this line
 * already has, and pipelinq keeps only the id it is given.
 *
 * The event class is named by string, so this app neither loads nor needs
 * humaniq: without humaniq there is nothing to ask and the line keeps its own
 * hours (decision 28 Nov 2026, option a).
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
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Time;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Humaniq\Event\TimeEntryRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One billing line's booking, asked of humaniq.
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
 */
class HumaniqBookingRequest {

	/**
	 * Humaniq's typed command to book hours.
	 *
	 * @var string
	 */
	public const EVENT_CLASS = 'OCA\\Humaniq\\Event\\TimeEntryRequestedEvent';

	/**
	 * The object type humaniq records the booking against.
	 *
	 * @var string
	 */
	public const DOMAIN_OBJECT_TYPE = 'pipelinq:billingTimeEntry';

	/**
	 * The booking's origin: an existing line moved onto a booking.
	 *
	 * @var string
	 */
	public const ORIGIN = 'migration';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher Sends the command to humaniq's listener.
	 * @param LoggerInterface  $logger     Logger.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function __construct(
		private IEventDispatcher $dispatcher,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether humaniq is installed and can be asked.
	 *
	 * @return bool True when humaniq's command class exists.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function isAvailable(): bool {
		return class_exists(self::EVENT_CLASS);
	}//end isAvailable()

	/**
	 * Ask humaniq for the booking of one billing line.
	 *
	 * @param string               $lineId The billing line's uuid; humaniq books once per line.
	 * @param array<string, mixed> $line   The billing line.
	 *
	 * @return array{status: string, entryId: string, reason: string} `status` is `booked`
	 *         (`entryId` names the humaniq TimeEntry), `refused` (humaniq said why in
	 *         `reason`) or `unavailable` (humaniq is absent or did not answer).
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	public function bookingFor(string $lineId, array $line): array {
		$event = $this->newCommand(request: $this->requestOf(lineId: $lineId, line: $line));
		if ($event === null) {
			return ['status' => 'unavailable', 'entryId' => '', 'reason' => ''];
		}

		try {
			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning('HumaniqBookingRequest: humaniq did not take the booking', ['line' => $lineId, 'exception' => $e->getMessage()]);
			return ['status' => 'unavailable', 'entryId' => '', 'reason' => ''];
		}

		return $this->outcomeOf(event: $event);
	}//end bookingFor()

	/**
	 * The command humaniq reads, from the line's own fields.
	 *
	 * @param string               $lineId The billing line's uuid.
	 * @param array<string, mixed> $line   The billing line.
	 *
	 * @return array<string, mixed> The request.
	 */
	private function requestOf(string $lineId, array $line): array {
		$description = trim((string)($line['description'] ?? ''));
		if ($description === '') {
			$description = trim((string)($line['title'] ?? ''));
		}

		if ($description === '') {
			$description = null;
		}

		return [
			'user' => trim((string)($line['user'] ?? '')),
			'date' => substr(trim((string)($line['date'] ?? '')), 0, 10),
			'hours' => ($line['hours'] ?? null),
			'description' => $description,
			'domainObjectType' => self::DOMAIN_OBJECT_TYPE,
			'domainObjectRef' => $lineId,
			'origin' => self::ORIGIN,
		];
	}//end requestOf()

	/**
	 * Humaniq's command, or null without humaniq. Protected so a test can
	 * hand in a stand-in with the same answer methods.
	 *
	 * @param array<string, mixed> $request The booking request.
	 *
	 * @return TimeEntryRequestedEvent|null The command.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#requirement-existing-billing-lines-are-moved-onto-bookings-req-tec-033
	 */
	protected function newCommand(array $request): ?object {
		if ($this->isAvailable() === false) {
			return null;
		}

		$class = self::EVENT_CLASS;
		return new $class(AppIdentity::APP_ID, $request);
	}//end newCommand()

	/**
	 * What humaniq answered on the command.
	 *
	 * @param TimeEntryRequestedEvent $event The dispatched command.
	 *
	 * @return array{status: string, entryId: string, reason: string} The outcome.
	 */
	private function outcomeOf(object $event): array {
		if ($event->isHandled() !== true) {
			return ['status' => 'unavailable', 'entryId' => '', 'reason' => ''];
		}

		$refusal = $event->getRefusal();
		if (is_array($refusal) === true) {
			$reason = (string)($refusal['code'] ?? '') . ': ' . (string)($refusal['reason'] ?? '');
			return ['status' => 'refused', 'entryId' => '', 'reason' => $reason];
		}

		$entryId = trim((string)(($event->getResult() ?? [])['entry']['id'] ?? ''));
		if ($entryId === '') {
			return ['status' => 'unavailable', 'entryId' => '', 'reason' => ''];
		}

		return ['status' => 'booked', 'entryId' => $entryId, 'reason' => ''];
	}//end outcomeOf()
}//end class
