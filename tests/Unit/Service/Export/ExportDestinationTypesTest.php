<?php

/**
 * Every destination type the BI export spec names is offered and accepted.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\ExportDestinationValidator;
use OCP\AppFramework\OCS\OCSBadRequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The seven warehouse and file destination types are in the destination
 * schema's type list, which the form offers, and the validator accepts each.
 */
#[CoversClass(ExportDestinationValidator::class)]
class ExportDestinationTypesTest extends TestCase {

	/**
	 * The types the spec requires.
	 *
	 * @var array<int, string>
	 */
	private const SPEC_TYPES = ['s3', 'azure_data_lake', 'gcs', 'bigquery', 'snowflake', 'sftp', 'postgres'];

	private const REGISTER_DIR = __DIR__ . '/../../../../lib/Settings/register.d';

	/**
	 * The destination schema with the highest version lists every type the spec requires.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-support-all-destination-types
	 */
	public function testTheDestinationSchemaOffersEveryType(): void {
		$enum = $this->destinationTypeEnum();

		foreach (self::SPEC_TYPES as $type) {
			$this->assertContains(needle: $type, haystack: $enum, message: "the destination schema offers $type");
		}
	}//end testTheDestinationSchemaOffersEveryType()

	/**
	 * A complete destination of each type passes validation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-support-all-destination-types
	 */
	public function testTheValidatorAcceptsEveryType(): void {
		$accepted = [];
		foreach (self::SPEC_TYPES as $type) {
			(new ExportDestinationValidator())->validate(
				data: [
					'name'              => "Warehouse $type",
					'type'              => $type,
					'connectorSourceId' => 'source-1',
					'pathTemplate'      => 'exports/{date}/{schema}.parquet',
				]
			);
			$accepted[] = $type;
		}

		$this->assertSame(expected: self::SPEC_TYPES, actual: $accepted);
	}//end testTheValidatorAcceptsEveryType()

	/**
	 * A type outside the list is refused with its name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-support-all-destination-types
	 */
	public function testATypeOutsideTheListIsRefused(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->expectExceptionMessage(message: "Unsupported destination type 'dropbox'.");

		(new ExportDestinationValidator())->validate(
			data: [
				'name'              => 'Elsewhere',
				'type'              => 'dropbox',
				'connectorSourceId' => 'source-1',
				'pathTemplate'      => 'exports/{date}.csv',
			]
		);
	}//end testATypeOutsideTheListIsRefused()

	/**
	 * The type enum of the exportDestination schema with the highest version.
	 *
	 * @return array<int, string>
	 */
	private function destinationTypeEnum(): array {
		$best = null;
		foreach ((array) glob(self::REGISTER_DIR . '/*.json') as $file) {
			$register = json_decode((string) file_get_contents((string) $file), true, 512, JSON_THROW_ON_ERROR);
			$schema   = ($register['components']['schemas']['exportDestination'] ?? null);
			if (is_array($schema) === false || isset($schema['properties']['type']['enum']) === false) {
				continue;
			}

			if ($best === null || version_compare((string) ($schema['version'] ?? '0'), (string) ($best['version'] ?? '0'), '>') === true) {
				$best = $schema;
			}
		}

		$this->assertNotNull(actual: $best, message: 'a register fragment defines the exportDestination type enum');

		return $best['properties']['type']['enum'];
	}//end destinationTypeEnum()
}//end class
