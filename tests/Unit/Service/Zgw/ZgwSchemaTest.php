<?php

/**
 * Unit tests for ZgwSchema.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Zgw;

use OCA\Pipelinq\Kernel\Contracts\ZgwRegisterAccessInterface;
use OCA\Pipelinq\Service\Zgw\ZgwSchema;
use PHPUnit\Framework\TestCase;

/**
 * The schema slugs are stored in the register, so the names must not change.
 */
class ZgwSchemaTest extends TestCase {

	/**
	 * The three slugs are the ones the ZGW register declares.
	 *
	 * @return void
	 */
	public function testTheSlugsAreTheOnesTheRegisterDeclares(): void {
		$this->assertSame(expected: 'zgwEndpoint', actual: ZgwSchema::ENDPOINT);
		$this->assertSame(expected: 'nrcAbonnement', actual: ZgwSchema::SUBSCRIPTION);
		$this->assertSame(expected: 'zgwResourceMapping', actual: ZgwSchema::MAPPING);
	}//end testTheSlugsAreTheOnesTheRegisterDeclares()

	/**
	 * The register access contract keeps its old constants, with the same slugs.
	 *
	 * @return void
	 */
	public function testTheContractConstantsNameTheSameSlugs(): void {
		$this->assertSame(expected: ZgwSchema::ENDPOINT, actual: ZgwRegisterAccessInterface::SCHEMA_ENDPOINT);
		$this->assertSame(expected: ZgwSchema::SUBSCRIPTION, actual: ZgwRegisterAccessInterface::SCHEMA_ABONN);
		$this->assertSame(expected: ZgwSchema::MAPPING, actual: ZgwRegisterAccessInterface::SCHEMA_MAPPING);
	}//end testTheContractConstantsNameTheSameSlugs()
}//end class
