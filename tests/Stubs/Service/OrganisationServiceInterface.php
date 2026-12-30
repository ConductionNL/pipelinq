<?php

/**
 * Test stub for OCA\OpenRegister\Service\OrganisationServiceInterface.
 *
 * Declaration only: this app hands the interface to ActorForwardingServices and
 * calls none of its methods.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

if (interface_exists(OrganisationServiceInterface::class) === false) {
	/**
	 * Stub interface for OrganisationServiceInterface, used only in standalone unit tests.
	 */
	interface OrganisationServiceInterface {
	}
}
