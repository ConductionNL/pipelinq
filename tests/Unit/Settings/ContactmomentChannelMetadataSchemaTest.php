<?php

/**
 * A contactmoment with channel metadata against the ticket schema as it ships.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/contactmomenten/spec.md#scenario-create-a-contactmoment-with-channel-metadata
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\TicketService;
use OCP\App\IAppManager;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A contactmoment is a ticket with `ticketType` interaction (TicketService::TYPE_CONTACTMOMENT). OpenRegister
 * validates the ticket schema on every save and stores only declared
 * properties, so the schema decides whether a channel's metadata envelope and
 * an ISO 8601 duration are kept. The schema is read through the loader
 * OpenRegister's import uses (the register with every `register.d` fragment).
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ContactmomentChannelMetadataSchemaTest extends TestCase {

	/**
	 * The keywords of a property a standard JSON Schema validator understands.
	 *
	 * @var array<int, string>
	 */
	private const KEYWORDS = ['type', 'enum', 'format', 'pattern', 'minLength', 'maxLength', 'properties', 'additionalProperties', 'required'];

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
	 * Whether a payload validates against the declared properties and the required list.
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
	 * A telephone contactmoment keeps its metadata envelope as given, keys and values unchanged.
	 *
	 * @return void
	 */
	public function testChannelMetadataIsStoredAsGiven(): void {
		$schema   = $this->ticketSchema();
		$metadata = ['gespreksduur' => 'PT4M23S', 'richting' => 'inkomend'];

		$verdict = $this->judge(
			schema: $schema,
			payload: [
				'ticketType'      => TicketService::TYPE_CONTACTMOMENT,
				'title'           => 'Terugbelverzoek',
				'channel'         => 'telefoon',
				'channelMetadata' => $metadata,
			],
		);
		$this->assertTrue(condition: $verdict['valid'], message: $verdict['error']);

		// An object with no declared keys and no additionalProperties limit takes any envelope whole.
		$declared = $schema['properties']['channelMetadata'];
		$this->assertSame(expected: 'object', actual: $declared['type']);
		$this->assertArrayNotHasKey(key: 'properties', array: $declared);
		$this->assertNotSame(expected: false, actual: ($declared['additionalProperties'] ?? true));

		$refused = $this->judge(
			schema: $schema,
			payload: ['ticketType' => TicketService::TYPE_CONTACTMOMENT, 'title' => 'Terugbelverzoek', 'channelMetadata' => 'PT4M23S inkomend'],
		);
		$this->assertFalse(condition: $refused['valid'], message: 'a flattened string is not an envelope');
	}//end testChannelMetadataIsStoredAsGiven()

	/**
	 * The duration field takes an ISO 8601 duration.
	 *
	 * @return void
	 */
	public function testDurationTakesAnIso8601Duration(): void {
		$schema = $this->ticketSchema();

		foreach (['PT4M23S', 'PT1H', 'P1DT2H30M'] as $duration) {
			$verdict = $this->judge(
				schema: $schema,
				payload: ['ticketType' => TicketService::TYPE_CONTACTMOMENT, 'title' => 'Gesprek', 'channel' => 'telefoon', 'duration' => $duration],
			);
			$this->assertTrue(condition: $verdict['valid'], message: "{$duration}: {$verdict['error']}");
		}
	}//end testDurationTakesAnIso8601Duration()
}//end class
