<?php

/**
 * Pipelinq BrokerCallSender.
 *
 * Sends one outbound call through the OpenRegister credential broker, in the typed form when
 * the installed OpenRegister has it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-11-24-pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Calls the broker's typed `send()` with a caller and an outbound call, and falls back to the
 * deprecated parameter-list `request()` on an OpenRegister release that does not ship the typed
 * classes yet. The fallback goes when the major release removes `request()`.
 *
 * @spec openspec/changes/archive/2026-11-24-pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
 */
class BrokerCallSender {
	/**
	 * The typed caller value the broker's `send()` takes.
	 *
	 * @var string
	 */
	public const CALLER_CLASS = 'OCA\\OpenRegister\\Kernel\\Contracts\\Integrations\\BrokerCaller';

	/**
	 * The typed outbound call value the broker's `send()` takes.
	 *
	 * @var string
	 */
	public const CALL_CLASS = 'OCA\\OpenRegister\\Kernel\\Contracts\\Integrations\\BrokerOutboundCall';

	/**
	 * Send one call through the broker.
	 *
	 * @param object               $broker The broker service.
	 * @param array<string, mixed> $call   The call: credentialId, appId, actingUserId, method, path, headers, body.
	 *
	 * @return mixed The broker's answer as it came back; the caller checks its shape.
	 *
	 * @spec openspec/changes/archive/2026-11-24-pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
	 */
	public function send(object $broker, array $call): mixed {
		if ($this->typedFormAvailable(broker: $broker) === true) {
			return $this->sendTyped(broker: $broker, call: $call);
		}

		return $this->sendLegacy(broker: $broker, call: $call);
	}//end send()

	/**
	 * Send through the broker's typed `send()`.
	 *
	 * @param object               $broker The broker service.
	 * @param array<string, mixed> $call   The call, as for send().
	 *
	 * @return mixed The broker's answer.
	 */
	private function sendTyped(object $broker, array $call): mixed {
		$callerClass   = self::CALLER_CLASS;
		$outboundClass = self::CALL_CLASS;

		return $broker->send(
			new $callerClass($call['credentialId'], $call['appId'], $call['actingUserId']),
			new $outboundClass($call['method'], $call['path'], $call['headers'], $call['body'])
		);
	}//end sendTyped()

	/**
	 * Send through the deprecated parameter-list `request()`.
	 *
	 * @param object               $broker The broker service.
	 * @param array<string, mixed> $call   The call, as for send().
	 *
	 * @return mixed The broker's answer.
	 */
	private function sendLegacy(object $broker, array $call): mixed {
		return $broker->request(
			$call['credentialId'],
			$call['appId'],
			$call['method'],
			$call['path'],
			$call['headers'],
			$call['body'],
			$call['actingUserId']
		);
	}//end sendLegacy()

	/**
	 * Whether the broker and the installed OpenRegister both have the typed form.
	 *
	 * @param object $broker The broker service.
	 *
	 * @return bool
	 */
	private function typedFormAvailable(object $broker): bool {
		return method_exists(object_or_class: $broker, method: 'send') === true
			&& class_exists(class: self::CALLER_CLASS) === true
			&& class_exists(class: self::CALL_CLASS) === true;
	}//end typedFormAvailable()
}//end class
