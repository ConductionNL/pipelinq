<?php

/**
 * Base of the pipelinq dashboard widgets.
 *
 * What every pipelinq widget shares: the widget icon, no header link, and
 * loading the shared webpack chunks before the widget's own entry script.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\Dashboard\IWidget;
use OCP\Util;

/**
 * Shared icon, header URL and script loading of the pipelinq dashboard widgets.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */
abstract class AbstractPipelinqWidget implements IWidget {
	/**
	 * Ends every registrar's file name. Util::addScript adds the app's whole
	 * translation catalogue with a script unless its file name holds "l10n";
	 * the registrar loads the catalogue itself when the widget is drawn.
	 *
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	public const SCRIPT_SUFFIX = '-l10nOnDemand';

	/**
	 * The widget's own webpack entry, without the app-id prefix (e.g. `myLeadsWidget`).
	 *
	 * @return string The entry name
	 */
	abstract protected function scriptEntry(): string;

	/**
	 * Get the CSS class for the widget icon.
	 *
	 * @return string The icon CSS class
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 */
	public function getIconClass(): string {
		return 'icon-pipelinq-widget';
	}//end getIconClass()

	/**
	 * Get the URL for the widget header link.
	 *
	 * @return string|null The URL or null if none
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 */
	public function getUrl(): ?string {
		return null;
	}//end getUrl()

	/**
	 * Load the widget scripts and styles.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) — Nextcloud Util API is static by design
	 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
	 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	public function load(): void {
		// Only the widget's small registrar: Nextcloud runs load() for every enabled
		// widget on every Dashboard, shown or not. Vue, pinia, the widget component,
		// the shared nextcloud-vue code and its stylesheet load when the Dashboard
		// draws the widget (src/mountDashboardWidget.js). The file name holds "l10n" so
		// core adds no pipelinq catalogue with it; the registrar loads it then too.
		Util::addScript(AppIdentity::APP_ID, AppIdentity::APP_ID . '-' . $this->scriptEntry() . self::SCRIPT_SUFFIX);
		Util::addStyle(AppIdentity::APP_ID, 'dashboardWidgets');
	}//end load()
}//end class
