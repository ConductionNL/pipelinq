<?php

/**
 * What follows a website form submit once it is stored: its campaign touch and its count.
 *
 * Both are best effort. The submit is already stored when they run, so
 * neither may refuse it: a touch that cannot be written or a count that
 * cannot be kept is logged and the visitor still gets the submit's answer.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the follow-ups of a stored website form submit.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */
class SubmitFollowUps {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface              $logger  Logger. Submitted personal data MUST NOT be written here.
	 * @param SubmissionTouchRecorder|null $touches Records the submit's campaign values as a touchpoint.
	 * @param WebFormSubmissionCount|null  $counts  Counts the form's submits this month, for the Intake forms list.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?SubmissionTouchRecorder $touches=null,
		private readonly ?WebFormSubmissionCount $counts=null,
	) {

	}//end __construct()

	/**
	 * Record the stored submit's campaign touch and count it for its form.
	 *
	 * @param array<string, mixed> $form           The published form body with its `id`.
	 * @param array<string, mixed> $payload        The raw submitted fields.
	 * @param string|null          $idempotencyKey The submit's Idempotency-Key.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-on-client/specs/marketing-origin-on-client/spec.md#requirement-the-website-enquiry-form-keeps-campaign-values-req-moc-003
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function afterStored(array $form, array $payload, ?string $idempotencyKey=null): void {
		$this->touches?->record(form: $form, payload: $payload, idempotencyKey: $idempotencyKey);

		try {
			$this->counts?->record(formId: (string)($form['id'] ?? ''));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'Pipelinq: a website form submit was stored but not counted.',
				context: ['form' => ($form['id'] ?? null), 'exception' => $e]
			);
		}

	}//end afterStored()
}//end class
