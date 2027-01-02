<?php

/**
 * Test stub for OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices.
 *
 * Mirrors the real bundle
 * (openregister/lib/BackgroundJob/Support/ActorForwardingServices.php): the
 * same constructor and the same public readonly properties.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationServiceInterface;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

if (class_exists(ActorForwardingServices::class) === false) {
	/**
	 * Stub bundle for ActorForwardingServices, used only in standalone unit tests.
	 */
	final class ActorForwardingServices {

		/**
		 * The services an actor-forwarded job runs with.
		 *
		 * @param IUserSession $userSession Session to impersonate on / restore.
		 * @param IUserManager $userManager Resolver for the captured user id.
		 * @param OrganisationServiceInterface $organisation Active-organisation resolver.
		 * @param LoggerInterface $logger PSR logger shared with subclasses.
		 *
		 * @return void
		 */
		public function __construct(
			public readonly IUserSession $userSession,
			public readonly IUserManager $userManager,
			public readonly OrganisationServiceInterface $organisation,
			public readonly LoggerInterface $logger,
		) {
		}//end __construct()
	}
}
