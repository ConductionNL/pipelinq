<?php

/**
 * The history property on the SLA policy schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\Sla\SlaPolicyHistory;
use OCP\App\IAppManager;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Reads the register as the import composes it and validates a history the
 * controller writes against the declared property.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyHistory::class)]
class SlaPolicyHistorySchemaTest extends TestCase {

	/**
	 * The slaPolicy schema declares a history of entries, and what the server
	 * writes there is valid for it.
	 *
	 * @return void
	 */
	public function testTheWrittenHistoryIsValidForTheDeclaredProperty(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas']['slaPolicy'] ?? null);
		$this->assertIsArray(actual: $schema);
		$property = ($schema['properties']['history'] ?? null);
		$this->assertIsArray(actual: $property, message: 'slaPolicy declares no history.');
		$this->assertSame(expected: 'array', actual: $property['type']);
		$this->assertSame(
			expected: ['at', 'actor', 'actorName', 'justification', 'changes'],
			actual: array_keys($property['items']['properties'])
		);

		$history = (new SlaPolicyHistory())->append(
			before: ['targets' => [['kind' => 'resolution', 'duration' => 'PT40H']]],
			after: ['targets' => [['kind' => 'resolution', 'duration' => 'PT32H']]],
			entry: ['at' => '2026-12-08T12:00:00+00:00', 'actor' => 'anouk', 'actorName' => 'Anouk Bakker', 'justification' => 'Nieuwe servicenormen']
		);
		$value  = json_decode((string) json_encode($history));
		$result = (new Validator())->validate($value, (string) json_encode($property));
		$this->assertTrue(condition: $result->isValid());
	}//end testTheWrittenHistoryIsValidForTheDeclaredProperty()
}//end class
