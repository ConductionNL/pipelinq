<?php

/**
 * Pipelinq IdentityUnification.
 *
 * One run of the client/contact identity unification over a register.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * One unification run over a register: resolve every client, then every
 * contact, to a Nextcloud contact, and re-key the clients' contactmomenten.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityUnification {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig                   $appConfig           The app configuration (the schemas).
	 * @param ContactVcardServiceInterface $contactVcardService The existing vCard sync service (reused, no new engine).
	 * @param ContainerInterface           $container           The DI container (Contacts IManager).
	 * @param TicketServiceInterface       $ticketService       Resolver for the unified `ticket` supertype.
	 * @param LoggerInterface              $logger              The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContactVcardServiceInterface $contactVcardService,
		private readonly ContainerInterface $container,
		private readonly TicketServiceInterface $ticketService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Perform the full unification. Returns a counters summary plus the
	 * {objectId => contactsUid} audit map under the `auditMap` key.
	 *
	 * @param object $objectService The OR ObjectService (setRegister->setSchema->findAll/saveObject).
	 * @param string $register      The register id/slug.
	 *
	 * @return array<string,mixed> Counters + auditMap.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function migrate(object $objectService, string $register): array {
		$in = static fn (string $schema): IdentityCollection => new IdentityCollection(objectService: $objectService, register: $register, schema: $schema);

		// Contactmomenten live in the unified `ticket` schema and are narrowed by
		// the `ticketType` discriminator (unify-ticket-supertype).
		$moments = $in($this->ticketService->getSchemaId());

		$store    = new IdentityObjectStore(logger: $this->logger);
		$resolver = $this->resolver(store: $store);
		$tally    = new IdentityTally();
		$resolver->resolveClients(clients: $in($this->schemaOf(key: 'client_schema')), tally: $tally);
		$resolver->resolveContacts(contacts: $in($this->schemaOf(key: 'contact_schema')), tally: $tally);

		$rekeyer = new IdentityMomentRekeyer(store: $store, logger: $this->logger);
		return $tally->summary(momentsRekeyed: $rekeyer->rekey(moments: $moments, tally: $tally));
	}//end migrate()

	/**
	 * The configured schema id under an app-config key, or an empty string.
	 *
	 * @param string $key The app-config key.
	 *
	 * @return string The schema id.
	 */
	private function schemaOf(string $key): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
	}//end schemaOf()

	/**
	 * The resolver of one run, saving through the run's object store.
	 *
	 * @param IdentityObjectStore $store The object store of the run.
	 *
	 * @return IdentityResolver The resolver.
	 */
	private function resolver(IdentityObjectStore $store): IdentityResolver {
		return new IdentityResolver(
			container: $this->container,
			contactVcardService: $this->contactVcardService,
			appConfig: $this->appConfig,
			store: $store,
			logger: $this->logger
		);
	}//end resolver()
}//end class
