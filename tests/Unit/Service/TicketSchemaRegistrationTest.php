<?php

/**
 * The register import creates the ticket supertype and the app records its id.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Scenario 'Schema registration' of unify-ticket-supertype: the merged register
 * the import reads holds a `ticket` schema with the `ticketType` discriminator
 * and the unioned subtype fields, the install writes its id under
 * `ticket_schema`, and SchemaMapService resolves that id to `ticket`.
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[CoversClass(\OCA\Pipelinq\Service\SchemaMapService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class TicketSchemaRegistrationTest extends TestCase {

	/**
	 * The ticket schema carries the discriminator and the fields of every former subtype.
	 *
	 * @return void
	 */
	public function testTheImportedTicketSchemaHoldsTheDiscriminatorAndTheUnionedFields(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();

		$ticket = $register['components']['schemas']['ticket'];
		self::assertContains(needle: 'ticketType', haystack: $ticket['required']);
		self::assertSame(expected: 'string', actual: $ticket['properties']['ticketType']['type']);
		foreach (['request', 'complaint'] as $subtype) {
			self::assertContains(needle: $subtype, haystack: $ticket['properties']['ticketType']['enum']);
		}

		// Request fields, contact-moment fields and complaint fields on one schema.
		$unioned = [
			'pipeline',
			'stage',
			'caseReference',
			'channel',
			'outcome',
			'duration',
			'channelMetadata',
			'parentTicket',
			'complaintCategory',
		];
		foreach ($unioned as $field) {
			self::assertArrayHasKey(key: $field, array: $ticket['properties'], message: $field . ' is not on the ticket schema');
		}

		self::assertContains(
			needle: 'ticket',
			haystack: (array) $register['components']['registers']['pipelinq']['schemas']
		);
	}//end testTheImportedTicketSchemaHoldsTheDiscriminatorAndTheUnionedFields()

	/**
	 * The install writes `ticket_schema`, and the map resolves the id stored there to `ticket`.
	 *
	 * @return void
	 */
	public function testTheTicketSchemaIdIsRecordedUnderTicketSchemaAndResolvesToTicket(): void {
		$slugs = (new ReflectionClass(SettingsLoadService::class))->getConstant('SCHEMA_SLUGS');
		self::assertContains(needle: 'ticket', haystack: $slugs);
		self::assertSame(
			expected: 'ticket_schema',
			actual: (SettingsLoadService::SCHEMA_CONFIG_KEYS['ticket'] ?? 'ticket_schema')
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === 'ticket_schema') {
					return '417';
				}

				return $default;
			}
		);
		$map = new SchemaMapService(appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class));

		self::assertSame(expected: 'ticket', actual: $map->resolveEntityType(schemaId: '417'));
		self::assertNull(actual: $map->resolveEntityType(schemaId: '418'));
	}//end testTheTicketSchemaIdIsRecordedUnderTicketSchemaAndResolvesToTicket()
}//end class
