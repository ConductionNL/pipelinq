<?php

/**
 * Pipelinq DemoSeedValues.
 *
 * The value transforms every demo seeder applies to a seed-file row before it
 * is saved: date placeholders resolved to concrete dates, and seed-file keys
 * resolved to the uuids of objects already seeded.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Demo;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Placeholder and reference resolution shared by the demo seeders.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
 */
class DemoSeedValues {
	/**
	 * Marker prefix carried by every seeded object's lookup field; kept here for existing callers.
	 *
	 * @var string
	 */
	public const DEMO_PREFIX = DemoSeedMarker::PREFIX;

	/**
	 * Resolve `@days:N` / `@datetime:N` / `@week:D[THH:MM]` placeholders to
	 * concrete dates, in nested lists and objects too.
	 *
	 * `@days:N` and `@datetime:N` are N days from now, as a date and as a
	 * moment. `@week:D` is day D (0 is Monday, 6 is Sunday) of the seeded
	 * week as a date, `@week:DTHH:MM` that day at that time (see
	 * weekMonday()): a booking seeded with it always lands in the Bookings
	 * page's 'This week', whatever day the seed runs.
	 *
	 * @param array<string, mixed> $data Raw definition data.
	 *
	 * @return array<string, mixed> Data with date placeholders resolved.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 * @spec openspec/changes/services-and-resources-at-a-glance/tasks.md#4-example-data
	 */
	public function resolvePlaceholders(array $data): array {
		foreach ($data as $field => $value) {
			if (is_array($value) === true) {
				$data[$field] = $this->resolvePlaceholders(data: $value);
				continue;
			}

			if (is_string($value) === false) {
				continue;
			}

			$data[$field] = $this->resolveOne(value: $value);
		}

		return $data;
	}//end resolvePlaceholders()

	/**
	 * Resolve one placeholder string, or return the value unchanged.
	 *
	 * @param string $value The candidate placeholder.
	 *
	 * @return string The resolved date, moment, or the value itself.
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/tasks.md#4-example-data
	 */
	private function resolveOne(string $value): string {
		if (preg_match('/^@week:([0-6])(?:T([01]\d|2[0-3]):([0-5]\d))?$/', $value, $week) === 1) {
			$day = $this->weekMonday(today: new DateTimeImmutable())->modify(sprintf('+%d days', (int)$week[1]));
			if (isset($week[2]) === false) {
				return $day->format('Y-m-d');
			}

			return $day->setTime((int)$week[2], (int)$week[3])->format(DateTimeInterface::ATOM);
		}

		if (preg_match('/^@(days|datetime):(-?\d+)$/', $value, $matches) !== 1) {
			return $value;
		}

		$moment = (new DateTimeImmutable())->modify(sprintf('%+d days', (int)$matches[2]));
		if ($matches[1] === 'days') {
			return $moment->format('Y-m-d');
		}

		return $moment->format(DateTimeInterface::ATOM);
	}//end resolveOne()

	/**
	 * The Monday of the week `@week:` placeholders land in.
	 *
	 * The Bookings page's 'This week' is the coming seven days (board
	 * PqAppointments). On a weekday that holds the rest of the current ISO
	 * week; on a Saturday or Sunday the current week's working days are
	 * already behind it, so the seed fills the coming week instead and the
	 * page never opens empty on a weekend.
	 *
	 * @param DateTimeImmutable $today The day the seed runs.
	 *
	 * @return DateTimeImmutable Midnight of that Monday.
	 *
	 * @spec openspec/changes/archive/2026-11-16-services-and-resources-at-a-glance/tasks.md#4-example-data
	 */
	public function weekMonday(DateTimeImmutable $today): DateTimeImmutable {
		$weekend = ((int)$today->format('N') >= 6);
		if ($weekend === true) {
			return $today->modify('monday next week')->setTime(0, 0);
		}

		return $today->modify('monday this week')->setTime(0, 0);
	}//end weekMonday()

	/**
	 * Set one relation field from the seeded uuid map, when the definition
	 * names a key and that key has already been seeded.
	 *
	 * @param array<string, mixed> $data Definition data.
	 * @param array{definition: array<string, mixed>, uuids: array<string, string>, link: list<string>} $reference The full definition, the
	 *        already-seeded uuid map (section:key => uuid), and the link: the definition key naming the target
	 *        (e.g. 'clientKey'), the uuid-map section the key lives in (e.g. 'clients') and the field on $data to set.
	 *
	 * @return array<string, mixed> Data with the relation field set when resolvable.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	public function linkReference(array $data, array $reference): array {
		[$keyName, $section, $field] = $reference['link'];
		$definition = $reference['definition'];
		$uuids      = $reference['uuids'];
		if (isset($definition[$keyName]) === true && isset($uuids[$section . ':' . $definition[$keyName]]) === true) {
			$data[$field] = $uuids[$section . ':' . $definition[$keyName]];
		}

		return $data;
	}//end linkReference()

	/**
	 * Set a relation field on every entry of a list field from the seeded
	 * uuid map, the way linkReference() does for one top-level field.
	 *
	 * Each entry names its target under `$keyName`; that key is a seed-file
	 * key, never stored, so it is removed whether or not it resolves.
	 *
	 * @param array<string, mixed>  $data      Definition data.
	 * @param string                $listField Field on $data holding the list (e.g. 'resourceAssignments').
	 * @param array<string, string> $uuids     Already-seeded uuid map (section:key => uuid).
	 * @param array{0: string, 1: string, 2: string} $link The entry key name, the uuid-map section and the field to set.
	 *
	 * @return array<string, mixed> Data with each entry's relation field set when resolvable.
	 *
	 * @spec openspec/changes/services-and-resources-at-a-glance/tasks.md#4-example-data
	 */
	public function linkListReferences(array $data, string $listField, array $uuids, array $link): array {
		return $this->withLinkedList(data: $data, list: ['field' => $listField, 'link' => [...$link, $uuids]]);
	}//end linkListReferences()

	/**
	 * The data with each entry of its list field linked, when that field is a list.
	 *
	 * @param array<string, mixed>                                                                   $data Definition data.
	 * @param array{field: string, link: array{0: string, 1: string, 2: string, 3: array<string, string>}} $list The list field and the link.
	 *
	 * @return array<string, mixed>
	 */
	private function withLinkedList(array $data, array $list): array {
		$field = $list['field'];
		if (is_array($data[$field] ?? null) === false) {
			return $data;
		}

		$data[$field] = $this->linkedEntries(entries: $data[$field], link: $list['link']);

		return $data;
	}//end withLinkedList()

	/**
	 * The list entries with their relation field set from the seeded uuid map
	 * and their seed-file key removed.
	 *
	 * @param array<mixed>                                                 $entries The list entries.
	 * @param array{0: string, 1: string, 2: string, 3: array<string, string>} $link    Key name, uuid-map section, field, uuid map.
	 *
	 * @return array<mixed> The entries.
	 */
	private function linkedEntries(array $entries, array $link): array {
		[$keyName, $section, $field, $uuids] = $link;
		foreach ($entries as $i => $entry) {
			if (is_array($entry) === false || isset($entry[$keyName]) === false) {
				continue;
			}

			$uuid = ($uuids[$section . ':' . $entry[$keyName]] ?? null);
			unset($entry[$keyName]);
			if ($uuid !== null) {
				$entry[$field] = $uuid;
			}

			$entries[$i] = $entry;
		}

		return $entries;
	}//end linkedEntries()
}//end class
