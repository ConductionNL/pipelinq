<?php

/**
 * The agent panel's caller and open items as flat rows a page can list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Calls
 * @author   Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Calls;

/**
 * Turns the focused call of the panel's answer into rows.
 *
 * The rows carry what the hand-written panel worked out in the browser: who is
 * on the line, and the open tickets, case references and records elsewhere in
 * the order the board asks for, each with the address it opens (or none).
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
final class AgentPanelRows {

	/**
	 * Where a record of pipelinq's own opens.
	 *
	 * @var array<string, string>
	 */
	private const OWN_PATHS = [
		'ticket'  => '/apps/pipelinq/tickets/',
		'client'  => '/apps/pipelinq/clients/',
		'contact' => '/apps/pipelinq/contacts/',
	];

	/**
	 * Who is on the line, and the open items of the call.
	 *
	 * @param array<string, mixed>|null $call The focused call, or null without one.
	 *
	 * @return array{caller: array<string, mixed>|null, items: array<int, array<string, string>>} The rows.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	public function forCall(?array $call): array {
		if ($call === null) {
			return ['caller' => null, 'items' => []];
		}

		return [
			'caller' => $this->caller(call: $call),
			'items'  => array_merge(
				$this->tickets(call: $call),
				$this->cases(call: $call),
				$this->elsewhere(call: $call)
			),
		];
	}//end forCall()

	/**
	 * The name the telephony source resolved, else the one record the number matches.
	 *
	 * Several matches without a name give `several`, so the panel says so instead of picking one.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<string, mixed>|null The caller, or null when nothing matches.
	 */
	private function caller(array $call): ?array {
		$matches = $this->listOf(value: $call['inPipelinq'] ?? null);
		$only    = null;
		if (count($matches) === 1) {
			$only = $matches[0];
		}

		$name = (string) ($call['callerName'] ?? '');
		if ($name === '' && $only !== null) {
			$name = (string) ($only['name'] ?? '');
		}

		if ($name !== '') {
			return $this->knownCaller(name: $name, only: $only);
		}

		if (count($matches) > 1) {
			return ['name' => '', 'type' => '', 'href' => '', 'several' => true];
		}

		return null;
	}//end caller()

	/**
	 * A caller with a name, linked to the one record that matches the number.
	 *
	 * @param string                    $name The caller's name.
	 * @param array<string, mixed>|null $only The single matching record, if any.
	 *
	 * @return array<string, mixed> The caller.
	 */
	private function knownCaller(string $name, ?array $only): array {
		$type = '';
		$href = '';
		if ($only !== null) {
			$type = (string) ($only['type'] ?? '');
			$path = self::OWN_PATHS[$type] ?? '';
			if ($path !== '' && (string) ($only['id'] ?? '') !== '') {
				$href = $path . rawurlencode((string) $only['id']);
			}
		}

		return ['name' => $name, 'type' => $type, 'href' => $href, 'several' => false];
	}//end knownCaller()

	/**
	 * The open tickets of the caller's pipelinq records.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<int, array<string, string>> The items.
	 */
	private function tickets(array $call): array {
		$items = [];
		foreach ($this->listOf(value: $call['inPipelinq'] ?? null) as $match) {
			foreach ($this->listOf(value: $match['openTickets'] ?? null) as $ticket) {
				$id = (string) ($ticket['id'] ?? '');
				if ($id === '') {
					continue;
				}

				$title   = (string) ($ticket['title'] ?? '');
				$items[] = [
					'key'    => 'ticket:' . $id,
					'kind'   => 'ticket',
					'title'  => $this->orElse(value: $title, fallback: $id),
					'source' => 'pipelinq',
					'href'   => self::OWN_PATHS['ticket'] . rawurlencode($id),
				];
			}
		}

		return $items;
	}//end tickets()

	/**
	 * The case references the telephony source carried; they have no page to open.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<int, array<string, string>> The items.
	 */
	private function cases(array $call): array {
		$items = [];
		foreach ($this->listOf(value: $call['openCases'] ?? null) as $openCase) {
			$reference = (string) ($openCase['reference'] ?? '');
			if ($reference === '') {
				continue;
			}

			$source  = (string) ($openCase['source'] ?? '');
			$items[] = [
				'key'    => 'case:' . $source . ':' . $reference,
				'kind'   => 'case',
				'title'  => $reference,
				'source' => $source,
				'href'   => '',
			];
		}

		return $items;
	}//end cases()

	/**
	 * The caller's records in other apps, each opening in the owning app.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<int, array<string, string>> The items.
	 */
	private function elsewhere(array $call): array {
		$items = [];
		foreach ($this->listOf(value: $call['elsewhere'] ?? null) as $match) {
			$app = (string) ($match['app'] ?? '');
			$id  = (string) ($match['id'] ?? '');
			if ($app === '' || $id === '') {
				continue;
			}

			$items[] = [
				'key'    => 'elsewhere:' . $app . ':' . $id,
				'kind'   => 'elsewhere',
				'title'  => $this->orElse(value: (string) ($match['name'] ?? ''), fallback: $id),
				'source' => $app,
				'href'   => $this->elsewhereHref(match: $match),
			];
		}

		return $items;
	}//end elsewhere()

	/**
	 * The page of a record in another app: the owning app's own page when it gave a safe local path, else the OpenRegister object page.
	 *
	 * @param array<string, mixed> $match The match elsewhere.
	 *
	 * @return string The path, or '' when the match does not say where the row lives.
	 */
	private function elsewhereHref(array $match): string {
		$url = $match['url'] ?? null;
		if (is_string($url) === true && preg_match('/^\/[^\/\\\\]/', $url) === 1 && preg_match('/[\s{}]/', $url) !== 1) {
			return $url;
		}

		$register = (string) ($match['register'] ?? '');
		$schema   = (string) ($match['schema'] ?? '');
		$id       = (string) ($match['id'] ?? '');
		if ($register === '' || $schema === '' || $id === '') {
			return '';
		}

		return '/apps/openregister/objects/' . rawurlencode($register) . '/' . rawurlencode($schema) . '/' . rawurlencode($id);
	}//end elsewhereHref()

	/**
	 * The value when it is not empty, else the fallback.
	 *
	 * @param string $value    The value.
	 * @param string $fallback The fallback.
	 *
	 * @return string The one to show.
	 */
	private function orElse(string $value, string $fallback): string {
		if ($value === '') {
			return $fallback;
		}

		return $value;
	}//end orElse()

	/**
	 * The entries of a field that are arrays, or [] when it is missing or not a list.
	 *
	 * @param mixed $value The field.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end listOf()
}//end class
