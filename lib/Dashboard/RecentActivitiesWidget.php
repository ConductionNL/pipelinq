<?php

/**
 * Recent Activities dashboard widget.
 *
 * Shows recently modified leads and requests sorted by modification date.
 *
 * @category Dashboard
 * @package  OCA\Pipelinq\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

namespace OCA\Pipelinq\Dashboard;

use Override;

use OCP\IL10N;

/**
 * Recent Activities widget for the Nextcloud Dashboard.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */
class RecentActivitiesWidget extends AbstractPipelinqWidget {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Localisation service
	 */
	public function __construct(
		private IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Get the unique widget identifier.
	 *
	 * @return string The widget ID
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 */
	#[Override]
	public function getId(): string {
		return 'pipelinq_recent_activities_widget';
	}//end getId()

	/**
	 * Get the translated widget title.
	 *
	 * @return string The widget title
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 */
	#[Override]
	public function getTitle(): string {
		return $this->l10n->t('Recent Activities');
	}//end getTitle()

	/**
	 * Get the display order of this widget.
	 *
	 * @return int The sort order
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 */
	#[Override]
	public function getOrder(): int {
		return 12;
	}//end getOrder()

	/**
	 * The widget's own webpack entry.
	 *
	 * @return string The entry name
	 */
	#[Override]
	protected function scriptEntry(): string {
		return 'recentActivitiesWidget';
	}//end scriptEntry()
}//end class
