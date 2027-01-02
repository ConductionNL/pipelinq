<?php

/**
 * Pipelinq DeferringObjectListener.
 *
 * The services an object-event listener needs to filter by configured schema
 * and hand its work to the deferred listener job.
 *
 * @category Util
 * @package  OCA\Pipelinq\Listener\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener\Support;

use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\Kernel\Contracts\SchemaMapServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Base of the listeners that react to an object event on a configured schema
 * and defer the work, so each one declares only what it does with the event.
 *
 * @spec exclude shared plumbing of the classes that extend it, no spec surface of its own.
 */
abstract class DeferringObjectListener {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapServiceInterface $schemaMapService The schema map service.
	 * @param ContainerInterface        $container        The DI container (OpenRegister ObjectService and lazily resolved services).
	 * @param IAppConfig                $appConfig        The app configuration.
	 * @param ListenerDeferralService   $deferral         The actor-forwarding deferral service.
	 * @param LoggerInterface           $logger           The logger.
	 */
	public function __construct(
		protected SchemaMapServiceInterface $schemaMapService,
		protected ContainerInterface $container,
		protected IAppConfig $appConfig,
		protected ListenerDeferralService $deferral,
		protected LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the entity belongs to the lead (deal) schema.
	 *
	 * @param object $entity The object entity.
	 *
	 * @return bool True when the entity is a lead.
	 */
	protected function isLead(object $entity): bool {
		$entityType = $this->schemaMapService->resolveEntityType(schemaId: $entity->getSchema());
		return $entityType === 'lead';
	}//end isLead()
}//end class
