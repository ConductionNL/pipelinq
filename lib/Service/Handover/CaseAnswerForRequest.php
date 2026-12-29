<?php

/**
 * Pipelinq CaseAnswerForRequest.
 *
 * The answer that tells a customer which case their converted request became.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Handover
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Handover;

use Throwable;

/**
 * Appends the case answer to a request; needs `$l10n`, `objectService()` and `toArray()` of its class.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait CaseAnswerForRequest {

	/**
	 * The request with an answer to the customer that names the new case:
	 * its number and, when the case has one, its handler. The answer goes
	 * where every answer goes (`customerMessage`, appended to
	 * `portalAnswers`), so the portal shows it as it shows an answer.
	 *
	 * @param array<string, mixed> $request  The request ticket.
	 * @param string               $caseUuid The case the handoff created.
	 *
	 * @return array<string, mixed> The request with the answer.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-converting-can-tell-the-customer-the-case-number
	 */
	private function withCaseAnswer(array $request, string $caseUuid): array {
		$case    = ($this->loadAnyObject(id: $caseUuid) ?? []);
		$number  = (string)($case['identifier'] ?? ($case['caseNumber'] ?? ($case['reference'] ?? '')));
		$handler = (string)($case['assigneeName'] ?? ($case['handlerName'] ?? ''));

		$message = $this->l10n->t('Your request is now a case. You can follow it on your personal page.');
		if ($number !== '') {
			$message = $this->l10n->t('Your request is now case %1$s. You can follow it on your personal page.', [$number]);
		}

		if ($handler !== '') {
			$message .= ' ' . $this->l10n->t('%1$s handles the case.', [$handler]);
		}

		$answers = $request['portalAnswers'] ?? [];
		if (is_array($answers) === false) {
			$answers = [];
		}

		$answers[] = ['message' => $message, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z')];
		$request['customerMessage'] = $message;
		$request['portalAnswers']   = array_values($answers);
		return $request;
	}//end withCaseAnswer()

	/**
	 * An object by its UUID in whatever register holds it (the case the
	 * handoff made lives in the case app's register), or null.
	 *
	 * @param string $id The UUID.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function loadAnyObject(string $id): ?array {
		$objectService = $this->objectService();
		if ($objectService === null || $id === '') {
			return null;
		}

		try {
			$entity = $objectService->find(id: $id);
		} catch (Throwable $e) {
			return null;
		}

		if ($entity !== null) {
			return $this->toArray(value: $entity);
		}

		return null;
	}//end loadAnyObject()
}//end trait
