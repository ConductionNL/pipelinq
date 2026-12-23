<?php

/**
 * Pipelinq MailTransportLookup.
 *
 * Reads `mailTransport` rows from OpenRegister: one by id, or the default.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing\Transport;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\Support\CastSerialisedToArray;
use OCA\Pipelinq\Service\Support\ConfiguredMailTransportSchemaSlug;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Loads a `mailTransport` row by id or the one marked `default = true`, and
 * answers null when OpenRegister is missing or the read fails. Used only by
 * MailTransportService.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
 */
final class MailTransportLookup {
	use ConfiguredRegisterSlug;
	use ConfiguredMailTransportSchemaSlug;
	use CastSerialisedToArray;
	use ContainerObjectServiceLookup;

	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	private const DEFAULT_MAIL_TRANSPORT_SCHEMA_SLUG = 'mailTransport';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container that holds OpenRegister's ObjectService.
	 * @param IAppConfig         $appConfig The app config naming the register and schema.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load the `mailTransport` marked `default = true`.
	 *
	 * @return array<string, mixed>|null The row, or null when there is none or it cannot be read.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function loadDefault(): ?array {
		foreach ($this->findDefaultRows() as $row) {
			return $this->toArray(value: $row);
		}

		return null;
	}//end loadDefault()

	/**
	 * Load one `mailTransport` by id.
	 *
	 * @param string $id MailTransport UUID or slug.
	 *
	 * @return array<string, mixed>|null The row, or null when the id is empty, unknown or unreadable.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function loadOne(string $id): ?array {
		if ($id === '') {
			return null;
		}

		$found = $this->findTransport(id: $id);
		if ($found === null) {
			return null;
		}

		return $this->toArray(value: $found);
	}//end loadOne()

	/**
	 * Query the transport rows flagged as default; empty when the query cannot run.
	 *
	 * @return iterable<mixed>
	 */
	private function findDefaultRows(): iterable {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$rows = $objectService->findAll(
				config: [
					'filters' => [
						'register' => $this->getRegisterSlug(),
						'schema' => $this->getMailTransportSchemaSlug(),
						'default' => true,
					],
					'limit' => 1,
				],
			);
		} catch (Throwable $e) {
			$this->logger->warning('MailTransportService.loadDefaultTransport: findAll failed', ['exception' => $e->getMessage()]);
			return [];
		}

		return ($rows ?? []);
	}//end findDefaultRows()

	/**
	 * Look a transport up by id; null when the store is missing or the lookup fails.
	 *
	 * @param string $id MailTransport UUID or slug.
	 *
	 * @return mixed The raw stored object, or null.
	 */
	private function findTransport(string $id): mixed {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		try {
			return $objectService->find(
				id: $id,
				options: new ObjectFindOptions(
					register: $this->getRegisterSlug(),
					schema: $this->getMailTransportSchemaSlug()
				)
			);
		} catch (Throwable $e) {
			$this->logger->info('MailTransportService.loadOne: not found', ['id' => $id, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end findTransport()

	/**
	 * Resolve OpenRegister's `ObjectService` from the DI container.
	 *
	 * @return object|null
	 */
	private function objectService(): ?object {
		return $this->objectServiceOrNull(failure: 'MailTransportService.getObjectService: unavailable', errorKey: 'exception');
	}//end objectService()
}//end class
