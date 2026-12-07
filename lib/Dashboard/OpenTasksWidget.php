<?php

/**
 * Open tasks dashboard widget.
 *
 * Lists the current user's open tasks that have a deadline, overdue first, from the same worklist as My work.
 *
 * @category Dashboard
 * @package  OCA\Pipelinq\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Dashboard;

use OCP\IL10N;
use Override;

/**
 * Open tasks widget for the Nextcloud Dashboard.
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 */
class OpenTasksWidget extends AbstractPipelinqWidget {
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
	 * Get the widget ID.
	 *
	 * @return string The widget ID
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
	 */
	#[Override]
	public function getId(): string {
		return 'pipelinq_open_tasks_widget';
	}//end getId()

	/**
	 * Get the widget title.
	 *
	 * @return string The translated widget title
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
	 */
	#[Override]
	public function getTitle(): string {
		return $this->l10n->t('Open tasks');
	}//end getTitle()

	/**
	 * Get the widget display order.
	 *
	 * @return int The display order
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
	 */
	#[Override]
	public function getOrder(): int {
		return 17;
	}//end getOrder()

	/**
	 * The script entry this widget loads.
	 *
	 * @return string The webpack entry name
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
	 */
	#[Override]
	protected function scriptEntry(): string {
		return 'openTasksWidget';
	}//end scriptEntry()
}//end class
