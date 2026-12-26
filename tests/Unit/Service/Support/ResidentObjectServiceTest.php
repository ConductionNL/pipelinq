<?php

/**
 * Unit tests for the ResidentObjectService trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Support\ResidentObjectService;
use PHPUnit\Framework\TestCase;

/**
 * The resident views read OpenRegister through the ticket service's object service.
 *
 * @spec exclude shared plumbing of the resident view, no spec surface of its own.
 */
final class ResidentObjectServiceTest extends TestCase {

	/**
	 * The object service is the one the ticket service hands out.
	 *
	 * @return void
	 */
	public function testObjectServiceComesFromTheTicketService(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$tickets       = $this->createMock(TicketServiceInterface::class);
		$tickets->expects($this->once())->method('getObjectService')->willReturn($objectService);

		$host = new class($tickets) {
			use ResidentObjectService;

			public function __construct(public TicketServiceInterface $tickets) {
			}

			public function read(): ObjectServiceInterface {
				return $this->objectService();
			}
		};

		$this->assertSame($objectService, $host->read());
	}//end testObjectServiceComesFromTheTicketService()
}//end class
