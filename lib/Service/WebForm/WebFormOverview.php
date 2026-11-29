<?php

/**
 * What the Intake forms list shows next to each published form (board PqIntakeFormulier).
 *
 * Per published form: its submits this month ("41 deze maand") and whether it
 * needs a check ("Gekoppeld, controle nodig"). A published form needs a check
 * when publishing it now would be refused: the same check every save runs
 * (WebFormBindingCheck), read again because what it was checked against can
 * change after the save. A Nextcloud Forms question that is removed or
 * retyped, a destination field that became required, or a second form
 * published on the same key all leave a published form that would no longer
 * pass. A check that cannot run reads as needing one.
 *
 * Drafts and unpublished forms take no submits, so the list says that for
 * them and nothing is read here.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\WebForm;

use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads each published form's submits this month and whether it needs a check.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */
class WebFormOverview {

	/**
	 * Constructor.
	 *
	 * @param WebFormFinder                $finder The published forms.
	 * @param WebFormBindingCheckInterface $check  The check publishing runs.
	 * @param WebFormSubmissionCount       $counts The submits per form this month.
	 * @param LoggerInterface              $logger Logger, for a check that cannot run.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly WebFormFinder $finder,
		private readonly WebFormBindingCheckInterface $check,
		private readonly WebFormSubmissionCount $counts,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Every published form by its id: submits this month, whether it needs a check, and its findings.
	 *
	 * @return array<string, array{submissionsThisMonth: int, needsCheck: bool, findings: array<int, array<string, mixed>>}>
	 *
	 * @throws \RuntimeException When the register or webForm schema is not configured.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function forms(): array {
		$overview = [];
		foreach ($this->finder->allPublished() as $form) {
			$formId = (string)($form['id'] ?? '');
			if ($formId === '') {
				continue;
			}

			$findings = $this->findingsOf(form: $form);
			$overview[$formId] = [
				'submissionsThisMonth' => $this->counts->thisMonth(formId: $formId),
				'needsCheck' => ($findings !== []),
				'findings' => $findings,
			];
		}

		return $overview;

	}//end forms()

	/**
	 * What publishing the form now would be refused for; one finding when the check cannot run.
	 *
	 * @param array<string, mixed> $form The published form body with its `id`.
	 *
	 * @return array<int, array<string, mixed>> The findings.
	 */
	private function findingsOf(array $form): array {
		try {
			return array_values($this->check->findings(form: $form));
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: a published website form could not be checked.', ['form' => ($form['id'] ?? null), 'exception' => $e]);
			return [['property' => '', 'code' => 'check-failed', 'message' => 'The form could not be checked. Try again later.']];
		}

	}//end findingsOf()
}//end class
