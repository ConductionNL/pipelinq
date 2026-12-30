<?php

/**
 * Unit tests for PartyRelationshipController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PartyRelationshipController;
use OCA\Pipelinq\Service\Relationship\PartyRelationshipReader;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A party's relationships are answered with the party they are for.
 */
#[CoversClass(\OCA\Pipelinq\Controller\PartyRelationshipController::class)]
class PartyRelationshipControllerTest extends TestCase {

	/**
	 * The index names the party and carries what the reader read for it.
	 *
	 * @return void
	 */
	public function testTheIndexNamesThePartyAndCarriesItsRelationships(): void {
		$reader = $this->createMock(originalClassName: PartyRelationshipReader::class);
		$reader->expects($this->once())->method('read')->with('contact-1')
			->willReturn(['current' => [['id' => 'rel-1', 'label' => 'Manager of']], 'history' => []]);

		$response = (new PartyRelationshipController(
			request: $this->createMock(originalClassName: IRequest::class),
			reader: $reader
		))->index(partyId: 'contact-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(
			expected: ['party' => 'contact-1', 'current' => [['id' => 'rel-1', 'label' => 'Manager of']], 'history' => []],
			actual: $response->getData()
		);
	}//end testTheIndexNamesThePartyAndCarriesItsRelationships()
}//end class
