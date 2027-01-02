<?php

/**
 * Pipelinq QuoteSetting.
 *
 * Activity setting for quotes sent and accepted.
 *
 * @category Activity
 * @package  OCA\Pipelinq\Activity\Setting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Activity\Setting;

use OCP\IL10N;
use Override;

/**
 * Activity setting for quote events: a "Quotes" toggle with stream and mail.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-activity-setting-for-quotes
 */
class QuoteSetting extends PipelinqActivitySetting {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l The localization service.
	 */
	public function __construct(
		private IL10N $l,
	) {
	}//end __construct()

	/**
	 * Get the identifier for this setting.
	 *
	 * @return string The setting identifier.
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-per-category-notification-preferences-v1
	 */
	#[Override]
	public function getIdentifier(): string {
		return 'pipelinq_quotes';
	}//end getIdentifier()

	/**
	 * Get the name for this setting.
	 *
	 * @return string The setting name.
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-per-category-notification-preferences-v1
	 */
	#[Override]
	public function getName(): string {
		return $this->l->t('Quotes');
	}//end getName()

	/**
	 * Get the priority for this setting.
	 *
	 * @return int The priority.
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-per-category-notification-preferences-v1
	 */
	#[Override]
	public function getPriority(): int {
		return 52;
	}//end getPriority()

	/**
	 * The localization service the setting translates its names with.
	 *
	 * @return IL10N The localization service.
	 */
	#[Override]
	protected function l10n(): IL10N {
		return $this->l;
	}//end l10n()
}//end class
