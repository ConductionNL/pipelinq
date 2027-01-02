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

use OCP\IL10N;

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
	 * There is no call open for the agent.
	 */
	public const ABSENT_IDLE = 'idle';

	/**
	 * Calls are not mirrored on this instance.
	 */
	public const ABSENT_UNMIRRORED = 'unmirrored';

	/**
	 * Constructor.
	 *
	 * @param IL10N|null $l10n Translates the states the panel names; null leaves the English.
	 */
	public function __construct(
		private readonly ?IL10N $l10n = null,
	) {
	}//end __construct()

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
	 * @param array<string, mixed>|null $call     The focused call, or null without one.
	 * @param string                    $absence  Why there is no call (an ABSENT_* constant); read only without one.
	 *
	 * @return array{caller: array<string, mixed>, items: array<int, array<string, string>>} The rows.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	public function forCall(?array $call, string $absence = self::ABSENT_IDLE): array {
		if ($call === null) {
			return ['caller' => $this->stateCaller(text: $this->noCallText(absence: $absence)), 'items' => []];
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
	 * @return array<string, mixed> The caller, or the state that says there is none to name.
	 */
	private function caller(array $call): array {
		$matches = $this->listOf(value: $call['inPipelinq'] ?? null);
		$only    = null;
		if (count($matches) === 1) {
			$only = $matches[0];
		}

		$name    = $this->callerName(call: $call, only: $only);
		if ($name !== '') {
			return $this->knownCaller(name: $name, only: $only);
		}

		if (count($matches) > 1) {
			return ['several' => true] + $this->stateCaller(text: $this->text(text: 'Several clients or contacts have this number'));
		}

		return $this->stateCaller(text: $this->text(text: 'Unknown caller'));
	}//end caller()

	/**
	 * A caller row that carries a state in place of a name.
	 *
	 * @param string $text The text the panel shows.
	 *
	 * @return array<string, mixed> The caller row.
	 */
	private function stateCaller(string $text): array {
		return ['name' => $text, 'type' => '', 'href' => '', 'several' => false];
	}//end stateCaller()

	/**
	 * Why there is no call to show.
	 *
	 * @param string $absence Why there is no call.
	 *
	 * @return string The text.
	 */
	private function noCallText(string $absence): string {
		if ($absence === self::ABSENT_UNMIRRORED) {
			return $this->text(text: 'Calls are not mirrored on this instance, so the panel has nothing to show.');
		}

		return $this->text(text: 'No active call. The panel fills when a call comes in.');
	}//end noCallText()

	/**
	 * A text in the user's language when a translator is there.
	 *
	 * @param string $text The English text.
	 *
	 * @return string The text.
	 */
	private function text(string $text): string {
		if ($this->l10n === null) {
			return $text;
		}

		return $this->l10n->t($text);
	}//end text()

	/**
	 * The name the telephony source resolved, else the name of the one matching record.
	 *
	 * @param array<string, mixed>      $call The focused call.
	 * @param array<string, mixed>|null $only The single matching record, if any.
	 *
	 * @return string The name, or '' when there is none.
	 */
	private function callerName(array $call, ?array $only): string {
		$name = (string) ($call['callerName'] ?? '');
		if ($name === '' && $only !== null) {
			return (string) ($only['name'] ?? '');
		}

		return $name;
	}//end callerName()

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
		$rows = [];
		foreach ($this->listOf(value: $call['inPipelinq'] ?? null) as $match) {
			foreach ($this->listOf(value: $match['openTickets'] ?? null) as $ticket) {
				$rows[] = $this->ticketRow(ticket: $ticket);
			}
		}

		return array_values(array_filter($rows));
	}//end tickets()

	/**
	 * One open ticket as a row.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return array<string, string> The row, or [] for a ticket without an id.
	 */
	private function ticketRow(array $ticket): array {
		$id = (string) ($ticket['id'] ?? '');
		if ($id === '') {
			return [];
		}

		return [
			'key'    => 'ticket:' . $id,
			'kind'   => 'ticket',
			'kindLabel' => $this->text(text: 'Ticket'),
			'title'  => $this->orElse(value: (string) ($ticket['title'] ?? ''), fallback: $id),
			'source' => 'pipelinq',
			'href'   => self::OWN_PATHS['ticket'] . rawurlencode($id),
		];
	}//end ticketRow()

	/**
	 * The case references the telephony source carried; they have no page to open.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<int, array<string, string>> The items.
	 */
	private function cases(array $call): array {
		$rows = array_map(
			fn (array $openCase): array => $this->caseRow(openCase: $openCase),
			$this->listOf(value: $call['openCases'] ?? null)
		);

		return array_values(array_filter($rows));
	}//end cases()

	/**
	 * One case reference as a row.
	 *
	 * @param array<string, mixed> $openCase The case reference.
	 *
	 * @return array<string, string> The row, or [] for one without a reference.
	 */
	private function caseRow(array $openCase): array {
		$reference = (string) ($openCase['reference'] ?? '');
		if ($reference === '') {
			return [];
		}

		$source = (string) ($openCase['source'] ?? '');

		return [
			'key'    => 'case:' . $source . ':' . $reference,
			'kind'   => 'case',
			'kindLabel' => $this->text(text: 'Case'),
			'title'  => $reference,
			'source' => $source,
			'href'   => '',
		];
	}//end caseRow()

	/**
	 * The caller's records in other apps, each opening in the owning app.
	 *
	 * @param array<string, mixed> $call The focused call.
	 *
	 * @return array<int, array<string, string>> The items.
	 */
	private function elsewhere(array $call): array {
		$rows = array_map(
			fn (array $match): array => $this->elsewhereRow(match: $match),
			$this->listOf(value: $call['elsewhere'] ?? null)
		);

		return array_values(array_filter($rows));
	}//end elsewhere()

	/**
	 * One record in another app as a row.
	 *
	 * @param array<string, mixed> $match The match elsewhere.
	 *
	 * @return array<string, string> The row, or [] for one without an app or id.
	 */
	private function elsewhereRow(array $match): array {
		$app = (string) ($match['app'] ?? '');
		$id  = (string) ($match['id'] ?? '');
		if ($app === '' || $id === '') {
			return [];
		}

		return [
			'key'    => 'elsewhere:' . $app . ':' . $id,
			'kind'   => 'elsewhere',
			'kindLabel' => $this->text(text: 'Elsewhere'),
			'title'  => $this->orElse(value: (string) ($match['name'] ?? ''), fallback: $id),
			'source' => $app,
			'href'   => $this->elsewhereHref(match: $match),
		];
	}//end elsewhereRow()

	/**
	 * The page of a record in another app: the owning app's own page when it gave a safe local path, else the OpenRegister object page.
	 *
	 * @param array<string, mixed> $match The match elsewhere.
	 *
	 * @return string The path, or '' when the match does not say where the row lives.
	 */
	private function elsewhereHref(array $match): string {
		$url = $match['url'] ?? null;
		if (is_string($url) === true && $this->isSafeLocalPath(path: $url) === true) {
			return $url;
		}

		return $this->objectPage(match: $match);
	}//end elsewhereHref()

	/**
	 * Whether a path is a local one with no host, whitespace or braces in it.
	 *
	 * @param string $path The path.
	 *
	 * @return bool True for a safe local path.
	 */
	private function isSafeLocalPath(string $path): bool {
		return preg_match('/^\/[^\/\\\\]/', $path) === 1 && preg_match('/[\s{}]/', $path) !== 1;
	}//end isSafeLocalPath()

	/**
	 * The OpenRegister object page of a match, from its register, schema and id.
	 *
	 * @param array<string, mixed> $match The match elsewhere.
	 *
	 * @return string The path, or '' when the match does not say where the row lives.
	 */
	private function objectPage(array $match): string {
		$parts = [(string) ($match['register'] ?? ''), (string) ($match['schema'] ?? ''), (string) ($match['id'] ?? '')];
		if (in_array('', $parts, true) === true) {
			return '';
		}

		return '/apps/openregister/objects/' . implode('/', array_map('rawurlencode', $parts));
	}//end objectPage()

	/**
	 * The value when it is not empty, else the fallback.
	 *
	 * @param string $value    The value.
	 * @param string $fallback The fallback.
	 *
	 * @return string The one to show.
	 */
	private function orElse(string $value, string $fallback): string {
		return (string) current(array_filter([$value, $fallback], static fn (string $text): bool => $text !== ''));
	}//end orElse()

	/**
	 * The entries of a field that are arrays, or [] when it is missing or not a list.
	 *
	 * @param mixed $value The field.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function listOf(mixed $value): array {
		return array_values(array_filter((array) $value, 'is_array'));
	}//end listOf()
}//end class
