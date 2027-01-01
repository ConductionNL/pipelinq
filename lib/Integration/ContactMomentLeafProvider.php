<?php

/**
 * Pipelinq ContactMomentLeafProvider.
 *
 * The data half of the `pipelinq-contact-moments` leaf: the contract a host
 * app calls to list the contact moments filed on one of its objects, and to
 * append a new one. One contact moment schema exists in the fleet, pipelinq's,
 * and a case app reaches it through this provider rather than declaring a
 * second schema under the same global slug.
 *
 * Two rules the provider keeps, both of them ADR-066 decision 2:
 *
 *   1. It calls nothing in the consuming app. The host is an opaque uuid; the
 *      provider reads it only to decide whether the caller may see it.
 *   2. It refuses a caller who cannot read the host. OpenRegister's own RBAC
 *      answers that question: `find()` returns null for an object the acting
 *      user may not read, so the guard is the register's, not a second
 *      permission model of pipelinq's.
 *
 * @category Integration
 * @package  OCA\Pipelinq\Integration
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Integration;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\Pipelinq\Kernel\Contracts\ContactMomentFilingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactMomentLeafProviderInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyIndicatorServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCP\IUserSession;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * List and append the contact moments filed on a host object.
 *
 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
 */
class ContactMomentLeafProvider implements ContactMomentLeafProviderInterface {
	/**
	 * The leaf id a host declares in its schema's `linkedTypes`.
	 *
	 * @var string
	 */
	public const LEAF_ID = 'pipelinq-contact-moments';

	/**
	 * The render-surface id that draws the leaf's data.
	 *
	 * @var string
	 */
	public const PANEL_ID = 'pipelinq-contact-moments-panel';

	/**
	 * Hard ceiling on a page, per ADR-058: a leaf never scans a whole schema.
	 *
	 * @var int
	 */
	public const MAX_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket` supertype.
	 * @param ContactMomentFilingServiceInterface $filingService The case set a contact moment is filed on.
	 * @param PartyIndicatorServiceInterface $indicatorService The party's standing indicators.
	 * @param IUserSession $userSession The acting user, stamped as the agent.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private readonly TicketServiceInterface $ticketService,
		private readonly ContactMomentFilingServiceInterface $filingService,
		private readonly PartyIndicatorServiceInterface $indicatorService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The contact moments filed on one host object, newest first.
	 *
	 * @param string $hostId The host object's uuid.
	 * @param int $limit Page size, capped at MAX_LIMIT.
	 * @param string $partyId The party whose standing indicators ride along, or
	 *   an empty string to answer without them.
	 *
	 * @return array<string, mixed> `status` plus either `contactMoments` or `error`.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
	 */
	#[Override]
	public function list(string $hostId, int $limit = self::DEFAULT_LIMIT, string $partyId = ''): array {
		return $this->listed(hostId: trim($hostId), page: ['limit' => max(1, min($limit, self::MAX_LIMIT)), 'partyId' => $partyId]);
	}//end list()

	/**
	 * The newest contact moments on a host, with the party's indicators.
	 *
	 * @param string                              $hostId The trimmed host id.
	 * @param array{limit: int, partyId: string} $page   The capped page size and the party whose indicators to add.
	 *
	 * @return array<string, mixed> `status` plus either the moments and indicators, or `error`.
	 */
	private function listed(string $hostId, array $page): array {
		$refusal = $this->hostRefusal(hostId: $hostId);
		if ($refusal !== null) {
			return $refusal;
		}

		$moments = $this->newestMoments(hostId: $hostId, limit: $page['limit']);

		return [
			'status' => 200,
			'contactMoments' => $moments,
			'indicators' => $this->indicatorsOf(partyId: $page['partyId']),
		];
	}//end listed()

	/**
	 * The party's standing indicators; none when no party is named.
	 *
	 * The party's indicators travel with the panel, resolved live, so a KCC
	 * agent taking a call reads "agressie-registratie" BEFORE they speak.
	 * Nothing is copied onto a contact moment: this is a read.
	 *
	 * @param string $partyId The party, or an empty string.
	 *
	 * @return array<mixed> The indicators.
	 */
	private function indicatorsOf(string $partyId): array {
		if ($partyId === '') {
			return [];
		}

		return $this->indicatorService->resolve(partyId: trim($partyId));
	}//end indicatorsOf()

	/**
	 * The contact moments filed on a host, newest first, at most the limit.
	 *
	 * @param string $hostId The trimmed host object uuid.
	 * @param int    $limit  The capped page size.
	 *
	 * @return array<int, array<string, mixed>> The presented moments.
	 */
	private function newestMoments(string $hostId, int $limit): array {
		// MEMBERSHIP, not equality: one contact moment filed on three cases is
		// one record, and each of the three has to see it. Filtering on the
		// single `caseReference` would show it only on the primary, and an
		// absent row on the other two looks exactly like a case with no
		// contact moments. Still bounded by `limit` per ADR-058.
		$rows = $this->ticketService->findByType(
			ticketType: TicketServiceInterface::TYPE_CONTACTMOMENT,
			extraFilters: ['caseReferences' => $hostId],
			limit: $limit,
		);

		$moments = array_map(
			fn (mixed $row): array => $this->present(row: $row, hostId: $hostId),
			$rows
		);

		usort(
			$moments,
			static fn (array $a, array $b): int => strcmp((string)$b['occurredAt'], (string)$a['occurredAt'])
		);

		return $moments;
	}//end newestMoments()

	/**
	 * Append one contact moment to a host object.
	 *
	 * @param string $hostId The host object's uuid, written as `caseReference`.
	 * @param array<string, mixed> $payload Subject, channel, direction, outcome, summary.
	 *
	 * @return array<string, mixed> `status` plus either `contactMoment` or `error`.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
	 */
	#[Override]
	public function create(string $hostId, array $payload): array {
		$hostId = trim($hostId);
		// The read guard is the write guard: a caller who may not see the host
		// may not file anything against it either. Checked BEFORE any field
		// validation, so a refused caller learns nothing about the payload the
		// surface would have accepted.
		$refusal = $this->hostRefusal(hostId: $hostId);
		if ($refusal !== null) {
			return $refusal;
		}

		$refusal = $this->outboundRefusal(partyId: self::partyOf(payload: $payload), payload: $payload);
		if ($refusal !== null) {
			return $refusal;
		}

		$ticket = $this->ticketFrom(hostId: $hostId, payload: $payload);

		if ($ticket['title'] === '') {
			return ['status' => 400, 'error' => 'A contact moment requires a subject.'];
		}

		if ($ticket['channel'] === '') {
			return ['status' => 400, 'error' => 'A contact moment requires a channel.'];
		}

		return $this->appended(hostId: $hostId, ticket: $ticket);
	}//end create()

	/**
	 * The refusal for a blank host id (400) or a host the caller may not read (403), or null.
	 *
	 * @param string $hostId The trimmed host object id.
	 *
	 * @return array<string, mixed>|null The refusal, or null when the host may be used.
	 */
	private function hostRefusal(string $hostId): ?array {
		if ($hostId === '') {
			return ['status' => 400, 'error' => 'A host object id is required.'];
		}

		if ($this->canReadHost(hostId: $hostId) === false) {
			return ['status' => 403, 'error' => 'You may not read this object.'];
		}

		return null;
	}//end hostRefusal()

	/**
	 * Save the contact moment, answering 201 with the stored row or the failure.
	 *
	 * @param string               $hostId The host object id.
	 * @param array<string, mixed> $ticket The ticket to save.
	 *
	 * @return array<string, mixed>
	 */
	private function appended(string $hostId, array $ticket): array {
		try {
			$saved = $this->ticketService->save(
				ticketType: TicketServiceInterface::TYPE_CONTACTMOMENT,
				payload: $ticket,
			);
		} catch (InvalidArgumentException $e) {
			// The facet guard in TicketService, which names the field it missed.
			return ['status' => 400, 'error' => $e->getMessage()];
		} catch (Throwable $e) {
			$this->logger->error(
				'ContactMomentLeafProvider: failed to append a contact moment',
				['host' => $hostId, 'exception' => $e->getMessage()]
			);

			return ['status' => 500, 'error' => 'The contact moment could not be saved.'];
		}//end try

		return ['status' => 201, 'contactMoment' => $this->present(row: $saved, hostId: $hostId)];
	}//end appended()

	/**
	 * The refusal an outbound append meets, or null when it may go ahead.
	 *
	 * An outbound append against a blocking indicator is refused at the point
	 * of writing, naming the indicator. Pipelinq answers the question here
	 * because the panel is pipelinq's own surface; it still places no listener
	 * on anybody else's send path.
	 *
	 * @param string $partyId The party the moment names, or an empty string.
	 * @param array<string, mixed> $payload The append payload.
	 *
	 * @return array<string, mixed>|null The 409 answer, or null.
	 *
	 * @spec openspec/specs/party-fields-and-indicators/spec.md#requirement-pipelinq-shall-answer-whether-an-indicator-blocks-an-act-and-shall-not-intercept-it-req-pfi-004
	 */
	private function outboundRefusal(string $partyId, array $payload): ?array {
		if ($partyId === '' || trim((string)($payload['direction'] ?? '')) !== 'outbound') {
			return null;
		}

		$answer = $this->indicatorService->isBlocked(partyId: $partyId, act: 'send');
		if ($answer['blocked'] === false) {
			return null;
		}

		$labels = implode(', ', array_column($answer['indicators'], 'label'));

		return [
			'status' => 409,
			'error' => "Outbound contact with this party is blocked by {$labels}.",
			'indicators' => $answer['indicators'],
		];
	}//end outboundRefusal()

	/**
	 * The ticket an append payload becomes.
	 *
	 * @param string $hostId The host object's uuid.
	 * @param array<string, mixed> $payload The append payload.
	 *
	 * @return array<string, mixed> The ticket, ready for TicketService::save().
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
	 */
	private function ticketFrom(string $hostId, array $payload): array {
		$partyId = self::partyOf(payload: $payload);
		$ticket = [
			'title' => trim((string)($payload['title'] ?? $payload['subject'] ?? '')),
			'channel' => trim((string)($payload['channel'] ?? '')),
			'direction' => trim((string)($payload['direction'] ?? '')),
			'caseReference' => $hostId,
			'caseReferences' => [$hostId],
			'primaryCaseReference' => $hostId,
			'assignee' => $this->actingUserId(),
			'occurredAt' => $this->occurredAt(payload: $payload),
		] + self::describedFields(payload: $payload);

		if ($partyId !== '') {
			// Only when named: an empty string on a uuid property fails the
			// schema, and a contact moment on a case need not name a party.
			$ticket['client'] = $partyId;
		}

		return $ticket;
	}//end ticketFrom()

	/**
	 * The party an append payload names, or an empty string.
	 *
	 * @param array<string, mixed> $payload The append payload.
	 *
	 * @return string The party's uuid.
	 */
	private static function partyOf(array $payload): string {
		return trim((string)($payload['client'] ?? $payload['partyId'] ?? ''));
	}//end partyOf()

	/**
	 * The outcome and description an append payload names; a later non-empty source wins the description.
	 *
	 * @param array<string, mixed> $payload The append payload.
	 *
	 * @return array<string, string> The trimmed, non-empty fields.
	 */
	private static function describedFields(array $payload): array {
		$fields = [];
		foreach (['outcome' => 'outcome', 'summary' => 'description', 'description' => 'description'] as $from => $to) {
			$value = trim((string)($payload[$from] ?? ''));
			if ($value !== '') {
				$fields[$to] = $value;
			}
		}

		return $fields;
	}//end describedFields()

	/**
	 * Whether the acting user may read the host object.
	 *
	 * RBAC stays ON: `find()` answers null both for an object that does not
	 * exist and for one the caller may not see, and the provider treats the two
	 * the same on purpose. Telling them apart would tell an unauthorised caller
	 * that the object exists.
	 *
	 * @param string $hostId The host object's uuid.
	 *
	 * @return bool True when the object resolves for this caller.
	 */
	private function canReadHost(string $hostId): bool {
		try {
			return $this->ticketService->getObjectService()->find(id: $hostId) !== null;
		} catch (Throwable $e) {
			$this->logger->debug(
				'ContactMomentLeafProvider: host lookup failed, refusing',
				['host' => $hostId, 'exception' => $e->getMessage()]
			);

			return false;
		}
	}//end canReadHost()

	/**
	 * The acting user's id, or '' when there is no session.
	 *
	 * @return string The user id.
	 */
	private function actingUserId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end actingUserId()

	/**
	 * When the contact happened: what the caller said, else now.
	 *
	 * @param array<string, mixed> $payload The caller's payload.
	 *
	 * @return string An ISO-8601 instant.
	 */
	private function occurredAt(array $payload): string {
		$given = trim((string)($payload['occurredAt'] ?? ''));
		if ($given !== '') {
			return $given;
		}

		return (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
	}//end occurredAt()

	/**
	 * Present one stored ticket as a contact moment row.
	 *
	 * @param mixed $row The stored ticket.
	 * @param string $hostId The case this row is being rendered on, so the
	 *   shared marker can name the OTHER cases rather than this one.
	 *
	 * @return array<string, mixed> The leaf row.
	 */
	private function present(mixed $row, string $hostId = ''): array {
		$data = $this->asArray(row: $row);

		// A case the reader may not see is counted, not named. The permission
		// question is OpenRegister's, asked once per other case.
		$marker = $this->filingService->sharedMarker(
			moment: $data,
			hostId: $hostId,
			mayRead: fn (string $reference): bool => $this->canReadHost(hostId: $reference),
		);

		return [
			'id' => (string)($data['id'] ?? $data['uuid'] ?? ''),
			'subject' => (string)($data['title'] ?? ''),
			'channel' => (string)($data['channel'] ?? ''),
			'direction' => (string)($data['direction'] ?? ''),
			'agent' => (string)($data['assignee'] ?? ''),
			'occurredAt' => (string)($data['occurredAt'] ?? ''),
			'outcome' => (string)($data['outcome'] ?? ''),
			'summary' => (string)($data['description'] ?? ''),
			'primaryCase' => $this->filingService->primaryOf(moment: $data),
			'shared' => $marker['shared'],
			'alsoOnCases' => $marker['alsoOnCases'],
			'alsoOnHiddenCount' => $marker['hiddenCount'],
		];
	}//end present()

	/**
	 * A stored row as a plain array: an array as it is, a serialisable entity through its payload, anything else empty.
	 *
	 * @param mixed $row The stored row.
	 *
	 * @return array<string, mixed> The row data.
	 */
	private function asArray(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (($row instanceof \JsonSerializable) === true && is_array($row->jsonSerialize()) === true) {
			return $row->jsonSerialize();
		}

		return [];
	}//end asArray()
}//end class
