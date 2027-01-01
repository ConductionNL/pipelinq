<?php

/**
 * Tests for ProspectClientForm.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ProspectClientForm;
use PHPUnit\Framework\TestCase;

/**
 * A prospect becomes the same client form the list view sent.
 */
class ProspectClientFormTest extends TestCase {

	/**
	 * A complete prospect fills every field.
	 *
	 * @return void
	 */
	public function testACompleteProspectFillsEveryField(): void {
		$form = ProspectClientForm::fromProspect(
			prospect: [
				'tradeName'      => 'Acme BV',
				'kvkNumber'      => '12345678',
				'sbiDescription' => 'Software',
				'address'        => ['street' => 'Markt 1', 'city' => 'Utrecht'],
			],
			unknownName: 'Unknown company'
		);

		$this->assertSame(
			expected: ['name' => 'Acme BV', 'type' => 'organization', 'address' => 'Markt 1, Utrecht', 'notes' => 'KVK: 12345678 | Software'],
			actual: $form
		);
	}//end testACompleteProspectFillsEveryField()

	/**
	 * Missing parts are left out, never joined as empty pieces, and a nameless prospect gets the fallback name.
	 *
	 * @return void
	 */
	public function testMissingPartsAreLeftOut(): void {
		$form = ProspectClientForm::fromProspect(
			prospect: ['tradeName' => '  ', 'sbiDescription' => 'Retail', 'address' => ['city' => 'Zwolle']],
			unknownName: 'Unknown company'
		);

		$this->assertSame(
			expected: ['name' => 'Unknown company', 'type' => 'organization', 'address' => 'Zwolle', 'notes' => 'Retail'],
			actual: $form
		);
	}//end testMissingPartsAreLeftOut()

	/**
	 * An empty prospect still gives a valid organisation form.
	 *
	 * @return void
	 */
	public function testAnEmptyProspect(): void {
		$this->assertSame(
			expected: ['name' => 'Onbekend bedrijf', 'type' => 'organization', 'address' => '', 'notes' => ''],
			actual: ProspectClientForm::fromProspect(prospect: [], unknownName: 'Onbekend bedrijf')
		);
	}//end testAnEmptyProspect()
}//end class
