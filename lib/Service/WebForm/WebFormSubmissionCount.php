<?php

/**
 * How many submits a website form took this month (board PqIntakeFormulier, "41 deze maand").
 *
 * A tally per form and calendar month, nothing of the answers: pipelinq keeps
 * no submission store (decision 179), and the destination objects do not all
 * carry the form they came from. The tally lives in pipelinq's app config as
 * lazy keys, so it is not loaded on every request. One key per form holds the
 * month it counts and the count ("202611:41"); the first submit of a new month
 * starts it again at one, so last month's count is never read as this month's.
 *
 * Counting is best effort: two submits at the same instant may count as one.
 * The list shows it as an indication of use, not as an audit figure.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Counts each website form's submits in the current calendar month.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */
class WebFormSubmissionCount {

	/**
	 * Prefix of the app config key that holds one form's tally.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'web_form_submits_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig The app config the tallies live in.
	 * @param ITimeFactory $time      The clock: which month it is.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {

	}//end __construct()

	/**
	 * Count one submit of the form in the current month.
	 *
	 * @param string $formId The webForm's id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function record(string $formId): void {
		$key = self::keyFor(formId: $formId);
		if ($key === null) {
			return;
		}

		$month = $this->month();
		$count = ($this->countIn(key: $key, month: $month) + 1);
		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $month . ':' . $count, lazy: true);

	}//end record()

	/**
	 * The form's submits in the current month; 0 when none were counted.
	 *
	 * @param string $formId The webForm's id.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function thisMonth(string $formId): int {
		$key = self::keyFor(formId: $formId);
		if ($key === null) {
			return 0;
		}

		return $this->countIn(key: $key, month: $this->month());

	}//end thisMonth()

	/**
	 * The stored count under the key when it is for the month, else 0.
	 *
	 * @param string $key   The app config key.
	 * @param string $month The month as YYYYMM.
	 *
	 * @return int The count.
	 */
	private function countIn(string $key, string $month): int {
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '', lazy: true);
		$parts = explode(':', $stored, 2);
		if (count($parts) !== 2 || $parts[0] !== $month || ctype_digit($parts[1]) === false) {
			return 0;
		}

		return (int)$parts[1];

	}//end countIn()

	/**
	 * The current month as YYYYMM, in the server's time zone.
	 *
	 * @return string The month.
	 */
	private function month(): string {
		return $this->time->getDateTime()->format('Ym');

	}//end month()

	/**
	 * The app config key of a form's tally, or null for an id that cannot name one.
	 *
	 * App config keys hold at most 64 characters of letters, digits, dashes,
	 * dots and underscores; a webForm id is a uuid.
	 *
	 * @param string $formId The webForm's id.
	 *
	 * @return string|null The key.
	 */
	private static function keyFor(string $formId): ?string {
		if (preg_match('/^[A-Za-z0-9-]{1,40}$/', $formId) !== 1) {
			return null;
		}

		return self::KEY_PREFIX . $formId;

	}//end keyFor()
}//end class
