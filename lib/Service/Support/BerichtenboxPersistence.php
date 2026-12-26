<?php

/**
 * Pipelinq BerichtenboxPersistence.
 *
 * Saves Berichtenbox messages and replies in the configured register and schema.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use RuntimeException;

/**
 * Saves Berichtenbox messages and replies in the register the app config names.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BerichtenboxPersistence {

	/**
	 * The service that finds the configured register, built over the injected app config.
	 *
	 * Built here rather than injected: the constructor already wires every bridge
	 * collaborator, and one more parameter pushes it over the maintainability bound.
	 *
	 * @return RegisterResolverServiceInterface The register resolver.
	 */
	private function registerResolver(): RegisterResolverServiceInterface {
		return new RegisterResolverService(appConfig: $this->appConfig);
	}//end registerResolver()

	/**
	 * Persist a BerichtenboxMessage.
	 *
	 * @param array $payload Payload.
	 *
	 * @return array
	 *
	 * @psalm-suppress UnusedReturnValue queueOutboundMessage() returns it to its caller, which may discard it.
	 */
	private function saveMessage(array $payload): array {
		[$register, $schema] = $this->messageConfig();
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $payload['uuid'] ?? null);
		$saved   = $this->getObjectService()->saveObject(object: $payload, options: $options);
		return ($this->toArray(object: $saved) ?? $payload);
	}//end saveMessage()

	/**
	 * Persist a BerichtenboxReply.
	 *
	 * @param array $payload Payload.
	 *
	 * @return array
	 */
	private function saveReply(array $payload): array {
		$register = $this->registerResolver()->resolve();
		$schema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'berichtenboxReply_schema',
			''
		);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('BerichtenboxReply register or schema not configured.');
		}

		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $payload['uuid'] ?? null);
		$saved   = $this->getObjectService()->saveObject(object: $payload, options: $options);
		return ($this->toArray(object: $saved) ?? $payload);
	}//end saveReply()

	/**
	 * Resolve register + message schema config.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function messageConfig(): array {
		$register = $this->registerResolver()->resolve();
		$schema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'berichtenboxMessage_schema',
			''
		);
		if ($register === '' || $schema === '') {
			throw new RuntimeException('BerichtenboxMessage register or schema not configured.');
		}

		return [$register, $schema];
	}//end messageConfig()

	/**
	 * Get OR ObjectService.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end getObjectService()
}//end trait
