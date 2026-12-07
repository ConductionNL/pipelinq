<?php

/**
 * CRM figures dashboard widget.
 *
 * Four figures on the Nextcloud Dashboard: clients, open leads, pipeline
 * value and conversion, read from the same analytics endpoints as the
 * pipelinq dashboard.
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

use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\Dashboard\IConditionalWidget;
use OCP\IL10N;
use Override;

/**
 * CRM figures widget for the Nextcloud Dashboard.
 *
 * Its figures come from the analytics endpoints, which answer only a user
 * with CRM privilege; for anyone else the widget is not offered at all, so
 * it never appears under Customize as a widget that can only fail.
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
 */
class CrmFiguresWidget extends AbstractPipelinqWidget implements IConditionalWidget {
	/**
	 * Constructor.
	 *
	 * @param IL10N             $l10n      Localisation service
	 * @param CrmPrivilegeCheck $privilege Who may read the CRM analytics
	 */
	public function __construct(
		private IL10N $l10n,
		private CrmPrivilegeCheck $privilege,
	) {

	}//end __construct()

	/**
	 * Get the widget ID.
	 *
	 * @return string The widget ID
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
	 */
	#[Override]
	public function getId(): string {
		return 'pipelinq_crm_figures_widget';
	}//end getId()

	/**
	 * Get the widget title.
	 *
	 * @return string The translated widget title
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
	 */
	#[Override]
	public function getTitle(): string {
		return $this->l10n->t('CRM figures');
	}//end getTitle()

	/**
	 * Get the widget display order.
	 *
	 * @return int The display order
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
	 */
	#[Override]
	public function getOrder(): int {
		return 18;
	}//end getOrder()

	/**
	 * Whether the signed-in user is offered this widget: only a user the
	 * analytics endpoints answer (CRM privilege).
	 *
	 * @return bool True when the user may read the CRM figures
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
	 */
	#[Override]
	public function isEnabled(): bool {
		return $this->privilege->refusal() === null;
	}//end isEnabled()

	/**
	 * The script entry this widget loads.
	 *
	 * @return string The webpack entry name
	 *
	 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
	 */
	#[Override]
	protected function scriptEntry(): string {
		return 'crmFiguresWidget';
	}//end scriptEntry()
}//end class
