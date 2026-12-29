<?php

/**
 * Pipelinq SurveyTicketReader.
 *
 * Reads a ticket and its contact for the survey dispatch, from the
 * register and schemas the app is configured with.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-automated-invitation-dispatch-on-interaction-completion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a ticket and its contact for the survey dispatch.
 *
 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-automated-invitation-dispatch-on-interaction-completion
 */
class SurveyTicketReader {
	use ResolvesRegister;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     The configured register and contact schema.
	 * @param LoggerInterface        $logger        Where an unreadable object is named.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ticket's contact, shaped as the dispatch service reads a recipient.
	 *
	 * A ticket without a readable contact still goes to the service, which
	 * records the invitation as suppressed rather than dropping it.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return array<string, mixed> The contact, or only the ticket's client.
	 *
	 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-automated-invitation-dispatch-on-interaction-completion
	 */
	public function contactFor(array $ticket): array {
		$client = ['client' => (string)($ticket['client'] ?? '')];
		$uuid = trim((string)($ticket['contact'] ?? ''));
		if ($uuid === '') {
			return $client;
		}

		$contact = $this->read(
			uuid: $uuid,
			schema: $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '')
		);
		if ($contact === null) {
			return $client;
		}

		return array_merge($client, ['id' => $uuid], $contact);
	}//end contactFor()

	/**
	 * Read one object's data, or null when it is gone or unreadable.
	 *
	 * @param string $uuid The object uuid.
	 * @param string $schema The schema id.
	 *
	 * @return array<string, mixed>|null The data.
	 *
	 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-automated-invitation-dispatch-on-interaction-completion
	 */
	public function read(string $uuid, string $schema): ?array {
		$register = $this->resolvedRegisterId();
		if ($uuid === '' || $schema === '' || $register === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->warning(
				'SurveyDispatchListener: an object could not be read for the survey dispatch',
				['uuid' => $uuid, 'exception' => $e->getMessage()]
			);

			return null;
		}

		if ($object === null) {
			return null;
		}

		return $object->getObject();
	}//end read()
}//end class
