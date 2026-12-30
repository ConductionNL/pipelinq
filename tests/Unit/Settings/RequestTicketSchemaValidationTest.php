<?php

/**
 * A request against the ticket schema as it ships.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-crud-mvp
 * @spec openspec/specs/request-management/spec.md#requirement-request-validation-rules-mvp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A request is a ticket with `ticketType` request. OpenRegister validates the
 * ticket schema on every save, so the schema decides which request is stored
 * and which is refused. These tests read the ticket schema through the loader
 * OpenRegister's import uses (the register file with every `register.d`
 * fragment merged onto it) and validate request payloads against it.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class RequestTicketSchemaValidationTest extends TestCase {

	/**
	 * The keywords of a property a standard JSON Schema validator understands.
	 *
	 * `$ref` is left out on purpose: in this register it names a schema slug,
	 * not a JSON pointer.
	 *
	 * @var array<int, string>
	 */
	private const KEYWORDS = ['type', 'enum', 'format', 'pattern', 'minimum', 'maximum', 'minLength', 'maxLength', 'items'];

	/**
	 * The ticket schema as the import composes it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function ticketSchema(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(path: __DIR__, levels: 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas']['ticket'] ?? null);
		$this->assertIsArray(actual: $schema, message: 'The ticket schema was not read.');

		return $schema;
	}//end ticketSchema()

	/**
	 * Validate a payload against the standard keywords and the required list of the schema.
	 *
	 * @param array<string, mixed> $schema  The ticket schema.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return array{valid: bool, error: string} The verdict.
	 */
	private function judge(array $schema, array $payload): array {
		$properties = [];
		foreach (array_keys($payload) as $key) {
			$this->assertArrayHasKey(key: $key, array: $schema['properties'], message: "'{$key}' must be declared or storage drops it");
			$properties[$key] = array_intersect_key($schema['properties'][$key], array_flip(array: self::KEYWORDS));
		}

		$jsonSchema = json_decode(json: (string)json_encode(value: ['type' => 'object', 'required' => $schema['required'], 'properties' => $properties]));
		$result     = (new Validator())->validate(json_decode(json: (string)json_encode(value: $payload)), $jsonSchema);

		return ['valid' => $result->isValid(), 'error' => (string)json_encode(value: $result->error()?->args())];
	}//end judge()

	/**
	 * A request with every optional field validates, each field declared so it is stored.
	 *
	 * @return void
	 */
	public function testARequestWithAllOptionalFieldsIsStoredWithEveryField(): void {
		$schema  = $this->ticketSchema();
		$payload = [
			'ticketType'  => 'request',
			'title'       => 'Website redesign inquiry',
			'description' => 'Client wants a full redesign',
			'priority'    => 'high',
			'category'    => 'IT Services',
			'channel'     => 'email',
		];

		$verdict = $this->judge(schema: $schema, payload: $payload);
		$this->assertTrue(condition: $verdict['valid'], message: $verdict['error']);
	}//end testARequestWithAllOptionalFieldsIsStoredWithEveryField()

	/**
	 * A request without a title is refused, and the refusal names the title.
	 *
	 * @return void
	 */
	public function testARequestWithoutATitleIsRefusedNamingTheTitle(): void {
		$schema = $this->ticketSchema();
		$this->assertContains(needle: 'title', haystack: $schema['required']);

		$verdict = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'priority' => 'normal']);
		$this->assertFalse(condition: $verdict['valid']);
		$this->assertStringContainsString(needle: 'title', haystack: $verdict['error']);
	}//end testARequestWithoutATitleIsRefusedNamingTheTitle()

	/**
	 * An empty title is refused, as on create so on update; a title of one character is not.
	 *
	 * @return void
	 */
	public function testAnEmptyTitleIsRefused(): void {
		$schema = $this->ticketSchema();

		$empty = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'title' => '']);
		$this->assertFalse(condition: $empty['valid'], message: 'an empty title must be refused');

		$control = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'title' => 'A']);
		$this->assertTrue(condition: $control['valid'], message: $control['error']);
	}//end testAnEmptyTitleIsRefused()

	/**
	 * A priority outside low, normal, high and urgent is refused; those four are accepted.
	 *
	 * @return void
	 */
	public function testAPriorityOutsideTheFourLevelsIsRefused(): void {
		$schema = $this->ticketSchema();

		foreach (['low', 'normal', 'high', 'urgent'] as $priority) {
			$verdict = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'title' => 'Melding', 'priority' => $priority]);
			$this->assertTrue(condition: $verdict['valid'], message: "{$priority}: {$verdict['error']}");
		}

		$refused = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'title' => 'Melding', 'priority' => 'critical']);
		$this->assertFalse(condition: $refused['valid'], message: 'priority critical must be refused');
		$this->assertStringContainsString(needle: 'priority', haystack: $refused['error']);
	}//end testAPriorityOutsideTheFourLevelsIsRefused()

	/**
	 * A request has no queue property: the queue is the unassigned open tickets.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-an-unassigned-request-waits-in-the-queue
	 */
	public function testARequestCarriesNoQueueProperty(): void {
		$schema = $this->ticketSchema();

		$this->assertArrayNotHasKey(key: 'queue', array: $schema['properties']);
		$this->assertNotContains(needle: 'queue', haystack: $schema['required']);

		$verdict = $this->judge(schema: $schema, payload: ['ticketType' => 'request', 'title' => 'Aanvraag omgevingsvergunning', 'status' => 'new']);
		$this->assertTrue(condition: $verdict['valid'], message: $verdict['error']);
	}//end testARequestCarriesNoQueueProperty()
}//end class
