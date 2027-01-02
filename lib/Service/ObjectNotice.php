<?php

/**
 * Pipelinq ObjectNotice.
 *
 * The change a user is told about: what it is called, who is told, and who caused it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The title, recipient, object and author of a change notification.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
final class ObjectNotice {
	/**
	 * Constructor.
	 *
	 * @param string $title          The title of the object the notice is about.
	 * @param string $recipientId    The user to notify.
	 * @param string $objectId       The object id.
	 * @param string $author         The user who caused the change.
	 */
	public function __construct(
		public readonly string $title,
		public readonly string $recipientId,
		public readonly string $objectId,
		public readonly string $author,
	) {
	}//end __construct()
}//end class
