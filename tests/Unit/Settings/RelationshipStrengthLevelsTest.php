<?php

/**
 * The relationship schema offers three strength levels and defaults to medium.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#scenario-relationship-strength-levels
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class RelationshipStrengthLevelsTest extends TestCase {

	/**
	 * The strength property of the relationship schema, as the register file declares it.
	 *
	 * @return array<string, mixed>
	 */
	private function strengthProperty(): array {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/pipelinq_register.json'), true, flags: JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['relationship']['properties']['strength'];
	}//end strengthProperty()

	/**
	 * A relationship can be set to strong, medium or weak and to nothing else.
	 *
	 * @return void
	 */
	public function testStrengthOffersExactlyStrongMediumAndWeak(): void {
		$this->assertSame(['strong', 'medium', 'weak'], $this->strengthProperty()['enum']);
	}//end testStrengthOffersExactlyStrongMediumAndWeak()

	/**
	 * A relationship saved without a strength is medium.
	 *
	 * @return void
	 */
	public function testStrengthDefaultsToMedium(): void {
		$this->assertSame('medium', $this->strengthProperty()['default']);
	}//end testStrengthDefaultsToMedium()
}//end class
