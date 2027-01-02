<?php

/**
 * Tests for BrokerCallSender.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall;
use OCA\Pipelinq\Service\BrokerCallSender;
use PHPUnit\Framework\TestCase;

class BrokerCallSenderTest extends TestCase {
	/**
	 * One call, as the two brokered transports build it.
	 *
	 * @return array<string, mixed>
	 */
	private function call(): array {
		return [
			'credentialId' => 'cred-1',
			'appId' => 'pipelinq',
			'actingUserId' => 'alice',
			'method' => 'POST',
			'path' => '/v1/charges',
			'headers' => ['Accept' => 'application/json'],
			'body' => '{"a":1}',
		];
	}//end call()

	/**
	 * A broker with `send()` gets the typed caller and outbound call, never the parameter list.
	 *
	 * @return void
	 */
	public function testItSendsTheTypedFormWhenTheBrokerHasIt(): void {
		$broker = new class () {
			/** @var array<int, object> */
			public array $received = [];

			/**
			 * Record the typed call.
			 *
			 * @param BrokerCaller       $caller The caller.
			 * @param BrokerOutboundCall $call   The call.
			 *
			 * @return array<string, mixed>
			 */
			public function send(BrokerCaller $caller, BrokerOutboundCall $call): array {
				$this->received = [$caller, $call];
				return ['status' => 201, 'headers' => [], 'body' => 'typed'];
			}

			/**
			 * The deprecated form, which must not be used.
			 *
			 * @return array<string, mixed>
			 */
			public function request(): array {
				return ['status' => 500, 'headers' => [], 'body' => 'deprecated'];
			}
		};

		$reply = (new BrokerCallSender())->send(broker: $broker, call: $this->call());

		$this->assertSame(expected: 'typed', actual: $reply['body']);
		[$caller, $outbound] = $broker->received;
		$this->assertSame(
			expected: ['cred-1', 'pipelinq', 'alice'],
			actual: [$caller->credentialId, $caller->appId, $caller->actingUserId]
		);
		$this->assertSame(
			expected: ['POST', '/v1/charges', ['Accept' => 'application/json'], '{"a":1}'],
			actual: [$outbound->method, $outbound->path, $outbound->headers, $outbound->body]
		);
	}//end testItSendsTheTypedFormWhenTheBrokerHasIt()

	/**
	 * A broker without `send()` still gets the parameter-list call, with every argument in place.
	 *
	 * @return void
	 */
	public function testItFallsBackToTheParameterListWhenTheBrokerLacksSend(): void {
		$broker = new class () {
			/** @var array<int, mixed> */
			public array $received = [];

			/**
			 * Record the parameter list.
			 *
			 * @param string               $credentialId The credential.
			 * @param string               $appId        The app.
			 * @param string               $method       The method.
			 * @param string               $path         The path.
			 * @param array<string, string> $headers     The headers.
			 * @param string|null          $body         The body.
			 * @param string|null          $actingUserId The user.
			 *
			 * @return array<string, mixed>
			 */
			public function request(
				string $credentialId,
				string $appId,
				string $method,
				string $path,
				array $headers = [],
				?string $body = null,
				?string $actingUserId = null,
			): array {
				$this->received = [$credentialId, $appId, $method, $path, $headers, $body, $actingUserId];
				return ['status' => 200, 'headers' => [], 'body' => 'legacy'];
			}
		};

		$reply = (new BrokerCallSender())->send(broker: $broker, call: $this->call());

		$this->assertSame(expected: 'legacy', actual: $reply['body']);
		$this->assertSame(
			expected: ['cred-1', 'pipelinq', 'POST', '/v1/charges', ['Accept' => 'application/json'], '{"a":1}', 'alice'],
			actual: $broker->received
		);
	}//end testItFallsBackToTheParameterListWhenTheBrokerLacksSend()
}//end class
