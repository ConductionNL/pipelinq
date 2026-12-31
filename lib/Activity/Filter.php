<?php

/**
 * Pipelinq Activity Filter.
 *
 * Filter for Pipelinq activity events in the activity stream.
 *
 * @category Activity
 * @package  OCA\Pipelinq\Activity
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

namespace OCA\Pipelinq\Activity;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\Activity\IFilter;
use OCP\IL10N;
use OCP\IURLGenerator;
use Override;

/**
 * Activity filter for Pipelinq events.
 *
 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
 */
class Filter implements IFilter {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l The localization service.
	 * @param IURLGenerator $urlGenerator The URL generator.
	 */
	public function __construct(
		private IL10N $l,
		private IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Get the unique identifier of the filter.
	 *
	 * @return string The filter identifier.
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function getIdentifier(): string {
		return AppIdentity::APP_ID;
	}//end getIdentifier()

	/**
	 * Get the human-readable name of the filter.
	 *
	 * @return string The filter name.
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function getName(): string {
		return $this->l->t('Pipelinq');
	}//end getName()

	/**
	 * Get the priority of the filter.
	 *
	 * @return int The filter priority.
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function getPriority(): int {
		return 50;
	}//end getPriority()

	/**
	 * Get the icon URL for the filter.
	 *
	 * @return string The icon URL.
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(appName: AppIdentity::APP_ID, file: 'app.svg')
		);
	}//end getIcon()

	/**
	 * Filter the activity types to show.
	 *
	 * @param array $types The available types.
	 *
	 * @return array<array-key, string> The filtered types.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) — $types required by IFilter interface
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function filterTypes(array $types): array {
		return ['pipelinq_assignment', 'pipelinq_stage_status', 'pipelinq_notes', 'pipelinq_deals', 'pipelinq_quotes'];
	}//end filterTypes()

	/**
	 * Get the allowed apps for this filter.
	 *
	 * @return array<array-key, string> The allowed app IDs.
	 * @spec openspec/specs/activity-stream-publishing/spec.md#requirement-activity-stream-publishing-uses-the-nextcloud-first-party-activity-api
	 */
	#[Override]
	public function allowedApps(): array {
		return [AppIdentity::APP_ID];
	}//end allowedApps()
}//end class
