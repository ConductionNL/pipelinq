<?php

/**
 * Pipelinq AvgRequestMapping.
 *
 * Maps a legacy AVG request onto an OpenRegister DSAR case.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Maps a legacy AVG request onto an OpenRegister DSAR case.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait AvgRequestMapping {

	/**
	 * Map one avgVerzoek (+ its satellites) to a dataSubjectRequest payload.
	 *
	 * @param array<string, mixed> $request The source object.
	 * @param array<string, mixed> $satellites Satellites indexed by schema then verzoekId.
	 *
	 * @return array<string, mixed> The OR case payload.
	 */
	private function mapRequest(array $request, array $satellites): array {
		$requestId = (string)($request['id'] ?? ($request['uuid'] ?? ''));
		$evidence  = (array)(($satellites['bewijs'][$requestId] ?? []));
		$weigering = (array)(($satellites['weigering'][$requestId] ?? []));
		$redactie  = $this->redactionsOf(evidence: $evidence, satellites: $satellites);

		$case = $this->baseCase(request: $request, weigering: $weigering);

		$this->applyExtension(case: $case, request: $request);

		$case = $this->copyOptionalFields(case: $case, request: $request);
		$case = $this->applyGround(case: $case, weigering: $weigering);
		$case = $this->applyCollection(case: $case, key: 'evidence', records: $this->mapEvidence(items: $evidence));
		$case = $this->applyCollection(case: $case, key: 'redactions', records: $this->mapRedactions(redactie: $redactie));

		return $case;
	}//end mapRequest()

	/**
	 * The fixed fields of a DSAR case: subject, type, status, dates, handler and notes.
	 *
	 * @param array<string, mixed> $request   The source object.
	 * @param array<string, mixed> $weigering The refusal satellites of the request.
	 *
	 * @return array<string, mixed> The case without extension, optional fields, ground or collections.
	 */
	private function baseCase(array $request, array $weigering): array {
		// Guaranteed present: migrateRequest() refuses an unmappable article before
		// we get here, rather than defaulting it to 'access' and filing an
		// erasure request as an access request.
		return $this->subjectOf(request: $request) + [
			'jurisdiction' => 'NL',
			'type' => self::ARTICLE_TYPE[(string)($request['artikel'] ?? '')],
			'status' => $this->mapStatus(request: $request),
			'receivedAt' => (string)($request['ingediendOp'] ?? ''),
			'handler' => (string)($request['behandelaar'] ?? ''),
			'dpiaRequired' => (bool)($request['dpiaFlag'] ?? false),
			'notes' => $this->migrationNotes(request: $request, weigering: $weigering),
		] + $this->dueAtOf(request: $request);
	}//end baseCase()

	/**
	 * The subject fields of a DSAR case.
	 *
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return array{subjectId: string, subjectType: string} The subject id and type.
	 */
	private function subjectOf(array $request): array {
		return [
			'subjectId' => $this->subjectIdOf(request: $request),
			'subjectType' => $this->subjectTypeOf(request: $request),
		];
	}//end subjectOf()

	/**
	 * The statutory deadline of a verzoek as a dueAt field, or nothing when it has none.
	 *
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return array<string, string> ['dueAt' => ...] or [].
	 */
	private function dueAtOf(array $request): array {
		$dueAt = (string)($request['wettelijkeTermijnVerloopt'] ?? '');
		if ($dueAt === '') {
			return [];
		}

		return ['dueAt' => $dueAt];
	}//end dueAtOf()

	/**
	 * The data subject of a verzoek: its contact, else its BSN, else its name.
	 *
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return string The subject id, `unknown` when the verzoek names none.
	 */
	private function subjectIdOf(array $request): string {
		$subjectId = (string)($request['verzoekerContact'] ?? '');
		if ($subjectId === '') {
			$subjectId = (string)($request['verzoekerBsn'] ?? ($request['verzoekerNaam'] ?? 'unknown'));
		}

		return $subjectId;
	}//end subjectIdOf()

	/**
	 * Whether the subject is a CRM contact or a natural person.
	 *
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return string `contact` or `natural-person`.
	 */
	private function subjectTypeOf(array $request): string {
		if (($request['verzoekerContact'] ?? '') !== '') {
			return 'contact';
		}

		return 'natural-person';
	}//end subjectTypeOf()

	/**
	 * The redaction actions of a verzoek's evidence, in evidence order.
	 *
	 * Redactions reach the verzoek only through its bewijsItems — they are
	 * indexed by `bewijsItemId`, the field they actually carry.
	 *
	 * @param array<int, mixed> $evidence The verzoek's bewijsItems.
	 * @param array<string, mixed> $satellites Satellites indexed by schema then id.
	 *
	 * @return array<int, mixed> The redaction actions.
	 */
	private function redactionsOf(array $evidence, array $satellites): array {
		$redactie = [];
		foreach ($evidence as $item) {
			$evidenceId = (string)(($item['id'] ?? ($item['uuid'] ?? '')));
			if ($evidenceId === '') {
				continue;
			}

			foreach ((array)($satellites['redactie'][$evidenceId] ?? []) as $action) {
				$redactie[] = $action;
			}
		}

		return $redactie;
	}//end redactionsOf()

	/**
	 * Copy the optional 1:1 string fields, only when present.
	 *
	 * @param array<string, mixed> $case The case payload.
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return array<string, mixed> The case payload.
	 */
	private function copyOptionalFields(array $case, array $request): array {
		foreach (['afgerondOp' => 'closedAt', 'outcome' => 'outcome', 'retentionTo' => 'retainUntil'] as $src => $dst) {
			if (($request[$src] ?? '') !== '') {
				$case[$dst] = (string)$request[$src];
			}
		}

		return $case;
	}//end copyOptionalFields()

	/**
	 * Attach the denial ground to the case when a weigering satellite exists.
	 *
	 * @param array<string, mixed> $case The case payload.
	 * @param array<string, mixed> $weigering The weigering satellite.
	 *
	 * @return array<string, mixed> The case with denialGround set when applicable.
	 */
	private function applyGround(array $case, array $weigering): array {
		$denialGround = $this->mapDenialGround(weigering: $weigering);
		if ($denialGround !== null) {
			$case['denialGround'] = $denialGround;
		}

		return $case;
	}//end applyGround()

	/**
	 * Attach a non-empty sub-collection (evidence / redactions) to the case.
	 *
	 * @param array<string, mixed> $case The case payload.
	 * @param string $key The case field name.
	 * @param array<int, array<string, string>> $records The mapped records.
	 *
	 * @return array<string, mixed> The case with the collection set when non-empty.
	 */
	private function applyCollection(array $case, string $key, array $records): array {
		if ($records !== []) {
			$case[$key] = $records;
		}

		return $case;
	}//end applyCollection()

	/**
	 * Map the source status to the OR status vocabulary.
	 *
	 * @param array<string, mixed> $request The source object.
	 *
	 * @return string The OR status.
	 */
	private function mapStatus(array $request): string {
		$status = (string)($request['status'] ?? '');
		if ((string)($request['artikel'] ?? '') === 'geen-avg') {
			return 'closed';
		}

		if ($status === 'completed') {
			$outcome = (string)($request['outcome'] ?? '');
			return (self::OUTCOME_TERMINAL_STATUS[$outcome] ?? 'closed');
		}

		return (self::STATUS_MAP[$status] ?? 'received');
	}//end mapStatus()

	/**
	 * Apply extension fields (extendedUntil / extensionReason) to the case.
	 *
	 * @param array<string, mixed> $case The case payload (by reference).
	 * @param array<string, mixed> $request The source object, carrying the base due date.
	 *
	 * @return void
	 */
	private function applyExtension(array &$case, array $request): void {
		$dueAt = (string)($request['wettelijkeTermijnVerloopt'] ?? '');
		$verlengdWith = (int)($request['verlengdMet'] ?? 0);
		if ($verlengdWith <= 0) {
			return;
		}

		$case['extensionReason'] = (string)($request['verlengingsgrond'] ?? '');
		if ($dueAt === '') {
			return;
		}

		try {
			$base = new DateTimeImmutable($dueAt);
			$case['extendedUntil'] = $base->modify(sprintf('+%d days', $verlengdWith))->format(DateTimeInterface::ATOM);
		} catch (\Throwable $e) {
			// Unparseable due date — leave extendedUntil unset (reason preserved).
		}
	}//end applyExtension()

	/**
	 * Nearest OR denial ground for a weigering satellite, or null.
	 *
	 * @param array<string, mixed> $weigering The weigering satellite (may be empty).
	 *
	 * @return string|null The OR denial ground.
	 */
	private function mapDenialGround(array $weigering): ?string {
		if ($weigering === []) {
			return null;
		}

		$grond = (string)($weigering['grond'] ?? '');
		return (self::DENIAL_GROUND[$grond] ?? 'not-applicable');
	}//end mapDenialGround()

	/**
	 * Map bewijsItem satellites to the OR evidence[] shape.
	 *
	 * @param array<mixed> $items The evidence satellites.
	 *
	 * @return array<int, array<string, string>> The evidence records.
	 */
	private function mapEvidence(array $items): array {
		$evidence = [];
		foreach ($items as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$evidence[] = [
				'sourceId' => (string)($item['bronApp'] ?? 'pipelinq-crm'),
				'contentHash' => (string)($item['contentHash'] ?? ('sha256:' . hash('sha256', (string)($item['id'] ?? '')))),
				'status' => 'collected',
			];
		}

		return $evidence;
	}//end mapEvidence()

	/**
	 * Map redactieActie satellites to the OR redactions[] shape.
	 *
	 * @param array<mixed> $redactie The redactie satellites.
	 *
	 * @return array<int, array<string, string>> The redaction records.
	 */
	private function mapRedactions(array $redactie): array {
		$redactions = [];
		foreach ($redactie as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$redactions[] = [
				'field' => (string)($item['veldpad'] ?? ''),
				'before' => (string)($item['voorWaarde'] ?? ''),
				'after' => (string)($item['naWaarde'] ?? ''),
				'ground' => (string)($item['grond'] ?? ''),
			];
		}

		return $redactions;
	}//end mapRedactions()

	/**
	 * Build the structured JSON migration notes block preserving NL extras.
	 *
	 * @param array<string, mixed> $request The source object.
	 * @param array<string, mixed> $weigering The weigering satellite (may be empty).
	 *
	 * @return string The JSON notes block.
	 */
	private function migrationNotes(array $request, array $weigering): string {
		$block = [
			'migratedFrom' => 'pipelinq/avgVerzoek',
			// The source's uuid, so the CASE records which verzoek it came from.
			// This is what makes the migration idempotent: the marker on the
			// source cannot be relied on (see alreadyMigrated()).
			'migratedFromId' => ($request['id'] ?? ($request['uuid'] ?? null)),
			'kenmerk' => ($request['kenmerk'] ?? null),
			'ingediendVia' => ($request['ingediendVia'] ?? null),
			'specifiekeVraag' => ($request['specifiekeVraag'] ?? null),
			'scope' => ($request['scope'] ?? null),
			'verzoekerBsnGeverifieerd' => ($request['verzoekerBsnGeverifieerd'] ?? null),
			'fgGeinformeerd' => ($request['fgGeinformeerd'] ?? null),
			'termijnOverschreden' => ($request['termijnOverschreden'] ?? null),
			'bewijsbundel' => ($request['bewijsbundel'] ?? null),
			'oorspronkelijkArtikel' => ($request['artikel'] ?? null),
		];

		if ($weigering !== []) {
			$block['weigeringTekst'] = ($weigering['weigering'] ?? null);
			$block['weigeringToelichting'] = ($weigering['toelichtingAvg23'] ?? null);
		}

		return (string)json_encode(array_filter($block, static fn ($v): bool => $v !== null));
	}//end migrationNotes()
}//end trait
