<?php

/**
 * Unit tests for the TicketContactmoment trait: argument refusal, payload and save.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support trait of the ticket work, the ticket specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use Exception;
use OCA\Pipelinq\Service\Support\TicketContactmoment;
use PHPUnit\Framework\TestCase;

/**
 * Logging a contact moment: what is refused, what is stored.
 */
class TicketContactmomentTest extends TestCase {

	/**
	 * A host with the collaborators the trait expects, exposing its methods.
	 *
	 * @param boolean        $configured Whether the app counts as configured.
	 * @param Exception|null $failure    An exception the save throws.
	 *
	 * @return object The host.
	 */
	private function host(bool $configured = true, ?Exception $failure = null): object {
		$mcp = new class () {
			public function error(string $code, string $message): array {
				return ['error' => $code, 'message' => $message];
			}

			public function fromException(string $operation, Exception $exception): array {
				return ['error' => 'failed', 'operation' => $operation, 'message' => $exception->getMessage()];
			}

			public function toArray(mixed $item): array {
				return (array)$item;
			}
		};

		return new class ($mcp, $configured, $failure) {
			use TicketContactmoment;

			private const TYPE_CONTACTMOMENT = 'contactmoment';

			private const DIRECTIONS = ['inbound', 'outbound'];

			public function __construct(private object $mcp, private bool $configured, private ?Exception $failure) {
			}

			private function isConfigured(): bool {
				return $this->configured;
			}

			private function save(string $ticketType, array $payload): array {
				if ($this->failure !== null) {
					throw $this->failure;
				}

				return ['uuid' => 'u-1', 'type' => $ticketType];
			}

			public function refusal(array $fields): ?array {
				return $this->contactmomentRefusal(fields: $fields);
			}

			public function payload(array $fields, array $optional): array {
				return $this->contactmomentPayload(fields: $fields, optional: $optional);
			}

			public function store(array $payload): array {
				return $this->saveContactmoment(payload: $payload);
			}
		};
	}

	public function testValidFieldsOnAConfiguredAppAreNotRefused(): void {
		$this->assertNull($this->host()->refusal(['subject' => 'Hi', 'direction' => 'inbound']));
	}

	public function testEmptyRequiredFieldIsNamed(): void {
		$refusal = $this->host()->refusal(['subject' => '', 'direction' => 'inbound']);
		$this->assertSame('invalid_arguments', $refusal['error']);
		$this->assertSame('Required argument subject is missing.', $refusal['message']);
	}

	public function testUnknownDirectionListsTheAllowedOnes(): void {
		$refusal = $this->host()->refusal(['subject' => 'Hi', 'direction' => 'sideways']);
		$this->assertSame('Argument direction must be one of inbound, outbound.', $refusal['message']);
	}

	public function testUnconfiguredAppIsRefusedAfterTheArguments(): void {
		$refusal = $this->host(configured: false)->refusal(['subject' => 'Hi', 'direction' => 'inbound']);
		$this->assertSame('not_configured', $refusal['error']);
	}

	public function testPayloadStampsTheMomentAndKeepsOnlyFilledOptionals(): void {
		$payload = $this->host()->payload(['subject' => 'Hi'], ['note' => 'x', 'empty' => '', 'none' => null, 'zero' => 0]);
		$this->assertSame('Hi', $payload['subject']);
		$this->assertSame('x', $payload['note']);
		$this->assertSame(0, $payload['zero']);
		$this->assertArrayNotHasKey('empty', $payload);
		$this->assertArrayNotHasKey('none', $payload);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $payload['occurredAt']);
	}

	public function testSavedMomentReturnsItsId(): void {
		$this->assertSame(['ticketId' => 'u-1'], $this->host()->store(['subject' => 'Hi']));
	}

	public function testFailedSaveIsTranslatedNotThrown(): void {
		$result = $this->host(failure: new Exception('boom'))->store(['subject' => 'Hi']);
		$this->assertSame('failed', $result['error']);
		$this->assertSame('log contactmoment', $result['operation']);
	}
}
