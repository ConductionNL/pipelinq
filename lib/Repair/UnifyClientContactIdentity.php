<?php

/**
 * Pipelinq UnifyClientContactIdentity.
 *
 * Idempotent, non-destructive repair step that makes the Nextcloud addressbook
 * the single person/organisation identity store for pipelinq (CROSS-APP
 * INTERFACE CONTRACT #2). For every existing `client` and `contact` object it
 * resolves an existing Nextcloud Contact (matching on email first, then KvK/ORG
 * for organisations) — or creates one from the object's existing identity
 * fields via the EXISTING ContactVcardService — and stores the resulting
 * `contactsUid` on the object. The (now denormalised) identity fields
 * (`name`/`email`/`phone`/`address`/`website`) are KEPT in place as the initial
 * mirror value; nothing is ever deleted. It then re-keys every contactmoment
 * interaction to the canonical `contactsUid` of its linked `client`, leaving
 * the contactmoment's `client` reference untouched as a soft back-reference.
 * Contactmomenten are a subtype of the unified `ticket` schema
 * (unify-ticket-supertype) and are read with a `ticketType=contactmoment`
 * filter rather than from a schema of their own.
 *
 * Provenance: one MDM `sourceRecord` (sourceSystem `pipelinq-identity-unify`) is
 * written per resolved object so the golden-record/dedup layer can later
 * collapse duplicate identities. The step never overwrites a non-empty
 * `contactsUid`, is safe to re-run, and is resumable after a partial run. It is
 * fail-safe: when OpenRegister or the Contacts manager is unavailable it logs a
 * warning and exits cleanly without marking the migration complete or deleting
 * any data.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * One-shot, re-runnable repair step that resolves every client/contact to a
 * Nextcloud Contact (contactsUid) and re-keys contactmoment interactions.
 *
 * The step itself only finds its target and reports; the resolution, the
 * contact matching, the provenance records and the re-keying are done by the
 * Identity* collaborators it builds from its own dependencies.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
class UnifyClientContactIdentity implements IRepairStep {
	use ContainerObjectServiceLookup;

	/**
	 * Constructor.
	 *
	 * @param IAppManager                  $appManager          The app manager.
	 * @param IAppConfig                   $appConfig           The app configuration.
	 * @param ContactVcardServiceInterface $contactVcardService The existing vCard sync service (reused, no new engine).
	 * @param ContainerInterface           $container           The DI container (OR ObjectService + Contacts IManager).
	 * @param TicketServiceInterface       $ticketService       Resolver for the unified `ticket` supertype.
	 * @param LoggerInterface              $logger              The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IAppConfig $appConfig,
		private readonly ContactVcardServiceInterface $contactVcardService,
		private readonly ContainerInterface $container,
		private readonly TicketServiceInterface $ticketService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec exclude repair-step display name accessor, no behavioural spec surface.
	 */
	#[Override]
	public function getName(): string {
		return 'Unify pipelinq client/contact identity on Nextcloud contacts (idempotent, non-destructive)';
	}//end getName()

	/**
	 * Run the migration.
	 *
	 * Fail-safe: every failure is caught and reported as a warning; the upgrade
	 * is never failed. Non-destructive: no identity field is deleted, no
	 * contactmoment.client reference is removed, no non-empty contactsUid is
	 * overwritten. Re-runnable and resumable.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$target = $this->migrationTarget(output: $output);
		if ($target === null) {
			return;
		}

		$result = $this->migrate(objectService: $target['objectService'], register: $target['register']);

		$output->info(
			sprintf(
				'Client/contact identity unification: %d clients linked, %d contacts linked, %d already-linked skipped, '
				. '%d contactmomenten re-keyed, %d unresolved. No identity field, contactmoment.client reference, '
				. 'or existing contactsUid was deleted or overwritten.',
				$result['clientsLinked'],
				$result['contactsLinked'],
				$result['skipped'],
				$result['momentsRekeyed'],
				$result['unresolved']
			)
		);
		$this->logger->info('Client/contact identity unification completed', $result);
	}//end run()

	/**
	 * The object service and register to migrate, or null (with a warning) when one is missing.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return array{objectService: object, register: string}|null The target, or null to skip.
	 */
	private function migrationTarget(IOutput $output): ?array {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			return self::skipped(output: $output, reason: 'OpenRegister not installed');
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($register === '') {
			return self::skipped(output: $output, reason: 'Pipelinq register not configured');
		}

		$objectService = $this->resolveObjectService();
		if ($objectService === null) {
			return self::skipped(output: $output, reason: 'OpenRegister ObjectService unavailable');
		}

		return ['objectService' => $objectService, 'register' => $register];
	}//end migrationTarget()

	/**
	 * Warn that the unification is skipped, and why.
	 *
	 * @param IOutput $output The output interface.
	 * @param string  $reason What is missing.
	 *
	 * @return null Always null, so a caller can return it as "skip".
	 */
	private static function skipped(IOutput $output, string $reason): null {
		$output->warning($reason . ' — skipping client/contact identity unification.');
		return null;
	}//end skipped()

	/**
	 * Perform the full unification. Returns a counters summary plus the
	 * {objectId => contactsUid} audit map under the `auditMap` key.
	 *
	 * Directly callable from a unit test with a stubbed ObjectService.
	 *
	 * @param object $objectService The OR ObjectService (setRegister->setSchema->findAll/saveObject).
	 * @param string $register The register id/slug.
	 *
	 * @return array<string,mixed> Counters + auditMap.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function migrate(object $objectService, string $register): array {
		$unification = new IdentityUnification(
			appConfig: $this->appConfig,
			contactVcardService: $this->contactVcardService,
			container: $this->container,
			ticketService: $this->ticketService,
			logger: $this->logger
		);
		return $unification->migrate(objectService: $objectService, register: $register);
	}//end migrate()

	/**
	 * Resolve the OpenRegister ObjectService, or null when unavailable.
	 *
	 * @return object|null The object service, or null.
	 */
	private function resolveObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'Identity unify: OpenRegister ObjectService not resolvable', errorKey: 'exception');
	}//end resolveObjectService()
}//end class
