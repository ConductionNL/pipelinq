<?php

/**
 * Pipelinq PartyRelationshipReader.
 *
 * A party's relationships as read from that party: rows that start at it read
 * their `type`, rows that only end at it read their `inverseType`, so one
 * stored row answers both parties (a guardian reads "guardian of", the ward
 * "in guardianship of"). A pair the contact page wrote (a row and its mirror)
 * is listed once. A relationship whose end date has passed is history, not
 * current.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Relationship
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Relationship;

use DateTimeImmutable;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a party's relationships with the label for its own direction.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
 */
class PartyRelationshipReader {

	private const LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (caller's RBAC).
	 * @param IAppConfig             $appConfig     The register and relationship schema ids.
	 * @param LoggerInterface        $logger        Logs a failed read.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The party's relationships, current and ended.
	 *
	 * @param string                 $partyId The party's uuid.
	 * @param DateTimeImmutable|null $today   The day "current" is judged on (default: today).
	 *
	 * @return array{current: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public function read(string $partyId, ?DateTimeImmutable $today=null): array {
		$outgoing = $this->rows(field: 'fromContact', partyId: $partyId);
		$incoming = $this->rows(field: 'toContact', partyId: $partyId);

		return $this->split(
			items: self::fromEitherSide(partyId: $partyId, outgoing: $outgoing, incoming: $incoming),
			today: ($today ?? new DateTimeImmutable('today'))->format('Y-m-d')
		);
	}//end read()

	/**
	 * The rows as read from the party, each pair once.
	 *
	 * @param string                           $partyId  The party's uuid.
	 * @param array<int, array<string, mixed>> $outgoing Rows that start at the party.
	 * @param array<int, array<string, mixed>> $incoming Rows that end at the party.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	public static function fromEitherSide(string $partyId, array $outgoing, array $incoming): array {
		$items = self::outgoingItems(partyId: $partyId, rows: $outgoing);
		$seen  = [];
		foreach ($items as $item) {
			$seen[$item['party'].'|'.$item['label']] = true;
		}

		foreach (self::incomingItems(partyId: $partyId, rows: $incoming) as $item) {
			if (isset($seen[$item['party'].'|'.$item['label']]) === false) {
				$items[] = $item;
			}
		}

		return $items;
	}//end fromEitherSide()

	/**
	 * The relationships this party starts, read in the type's own direction.
	 *
	 * @param string                           $partyId The party.
	 * @param array<int, array<string, mixed>> $rows    The stored rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function outgoingItems(string $partyId, array $rows): array {
		$items = [];
		foreach ($rows as $row) {
			if ((string) ($row['fromContact'] ?? '') === $partyId) {
				$items[] = self::item(row: $row, label: (string) ($row['type'] ?? ''), other: 'to');
			}
		}

		return $items;
	}//end outgoingItems()

	/**
	 * The relationships that point at this party, read in the inverse direction.
	 *
	 * @param string                           $partyId The party.
	 * @param array<int, array<string, mixed>> $rows    The stored rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function incomingItems(string $partyId, array $rows): array {
		$items = [];
		foreach ($rows as $row) {
			if ((string) ($row['toContact'] ?? '') !== $partyId) {
				continue;
			}

			$label = (string) ($row['inverseType'] ?? '');
			if ($label === '') {
				$label = (string) ($row['type'] ?? '');
			}

			$items[] = self::item(row: $row, label: $label, other: 'from');
		}

		return $items;
	}//end incomingItems()

	/**
	 * One relationship as the party reads it.
	 *
	 * @param array<string, mixed> $row   The stored row.
	 * @param string               $label The label for the reading direction.
	 * @param string               $other `to` or `from`: the end that is the other party.
	 *
	 * @return array<string, mixed>
	 */
	private static function item(array $row, string $label, string $other): array {
		$direction = 'incoming';
		if ($other === 'to') {
			$direction = 'outgoing';
		}

		return [
			'id' => (string) ($row['id'] ?? ($row['@self']['id'] ?? '')),
			'label' => $label,
			'party' => (string) ($row[$other.'Contact'] ?? ''),
			'partyType' => (string) ($row[$other.'Type'] ?? 'contact'),
			'category' => $row['category'] ?? null,
			'startDate' => $row['startDate'] ?? null,
			'endDate' => $row['endDate'] ?? null,
			'provenance' => $row['provenance'] ?? null,
			'direction' => $direction,
		];
	}//end item()

	/**
	 * Split items into current and history by end date.
	 *
	 * @param array<int, array<string, mixed>> $items The items.
	 * @param string                           $today Y-m-d.
	 *
	 * @return array{current: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>}
	 */
	private function split(array $items, string $today): array {
		$out = ['current' => [], 'history' => []];
		foreach ($items as $item) {
			$end = (string) ($item['endDate'] ?? '');
			if ($end !== '' && substr($end, 0, 10) < $today) {
				$out['history'][] = $item;
				continue;
			}

			$out['current'][] = $item;
		}

		return $out;
	}//end split()

	/**
	 * Relationship rows whose given end is the party.
	 *
	 * @param string $field   `fromContact` or `toContact`.
	 * @param string $partyId The party's uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $field, string $partyId): array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'relationship_schema', '');
		if ($register === '' || $schema === '' || $partyId === '') {
			return [];
		}

		try {
			$found = $this->objectService->findAll(
				[
					'filters' => ['register' => $register, 'schema' => $schema, $field => $partyId],
					'limit' => self::LIMIT,
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning('PartyRelationshipReader: relationships could not be read', ['exception' => $e->getMessage()]);

			return [];
		}

		return $this->arrayRows(found: $found);
	}//end rows()

	/**
	 * The array rows of an object listing, JSON-serialisable objects turned into arrays.
	 *
	 * @param iterable<mixed> $found The listing.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function arrayRows(iterable $found): array {
		$rows = [];
		foreach ($found as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end arrayRows()
}//end class
