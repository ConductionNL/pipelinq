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
	 * Resolves the clients and contacts of a collection.
	 *
	 * @var IdentityResolver
	 */
	private readonly IdentityResolver $resolver;

	/**
	 * Re-keys contactmomenten onto their client's contactsUid.
	 *
	 * @var IdentityMomentRekeyer
	 */
	private readonly IdentityMomentRekeyer $rekeyer;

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
		ContactVcardServiceInterface $contactVcardService,
		ContainerInterface $container,
		private readonly TicketServiceInterface $ticketService,
		LoggerInterface $logger,
	) {
		$store = new IdentityObjectStore(logger: $logger);
		$this->resolver = new IdentityResolver(
			container: $container,
			contactVcardService: $contactVcardService,
			appConfig: $appConfig,
			store: $store,
			logger: $logger
		);
		$this->rekeyer  = new IdentityMomentRekeyer(store: $store, logger: $logger);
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
		$clientSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		$contactSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');

		// Contactmomenten live in the unified `ticket` schema and are narrowed by
		// the `ticketType` discriminator (unify-ticket-supertype).
		$momentSchema = $this->ticketService->getSchemaId();

		$tally = new IdentityTally();
		$this->resolver->resolveClients(
			clients: new IdentityCollection(objectService: $objectService, register: $register, schema: $clientSchema),
			tally: $tally
		);
		$this->resolver->resolveContacts(
			contacts: new IdentityCollection(objectService: $objectService, register: $register, schema: $contactSchema),
			tally: $tally
		);

		$moments = new IdentityCollection(objectService: $objectService, register: $register, schema: $momentSchema);
		return $tally->summary(momentsRekeyed: $this->rekeyer->rekey(moments: $moments, tally: $tally));
	}//end migrate()
}//end class
