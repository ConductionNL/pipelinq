<?php

/**
 * Unit tests for the TicketSave trait.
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

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\TicketSave;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A ticket is saved sanitised, with its type, facet-checked, in the ticket register and schema;
 * a new ticket also takes its client's municipality.
 *
 * @spec exclude shared plumbing of the ticket service, no spec surface of its own.
 */
final class TicketSaveTest extends TestCase {

	/**
	 * A host using the trait.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param bool                   $configured    Whether the register and schema are configured.
	 * @param bool                   $facetsOk      Whether the facet check passes.
	 *
	 * @return object The host.
	 */
	private function host(ObjectServiceInterface $objectService, bool $configured=true, bool $facetsOk=true): object {
		return new class($objectService, $configured, $facetsOk) {
			use TicketSave;

			public function __construct(private ObjectServiceInterface $os, private bool $configured, private bool $facetsOk) {
			}

			public function isConfigured(): bool {
				return $this->configured;
			}

			public function sanitizeForSave(array $payload): array {
				unset($payload['secret']);
				return $payload;
			}

			private function assertFacetFields(string $ticketType, array $payload): void {
				if ($this->facetsOk === false) {
					throw new InvalidArgumentException('facet field missing for ' . $ticketType);
				}
			}

			private function withClientMunicipality(array $payload): array {
				$payload['municipality'] = 'Zuiddrecht';
				return $payload;
			}

			public function getObjectService(): ObjectServiceInterface {
				return $this->os;
			}

			public function getRegisterId(): string {
				return '3';
			}

			public function getSchemaId(): string {
				return '8';
			}
		};
	}//end host()

	/**
	 * A new ticket is saved sanitised, typed, with the client's municipality, in the ticket register and schema.
	 *
	 * @return void
	 */
	public function testNewTicketIsSavedTypedWithMunicipality(): void {
		$saved = $this->createMock(ObjectEntityInterface::class);
		$os    = $this->createMock(ObjectServiceInterface::class);
		$os->expects($this->once())
			->method('saveObject')
			->with(
				['title' => 'Printer', 'ticketType' => 'request', 'municipality' => 'Zuiddrecht'],
				$this->callback(static fn (ObjectSaveOptions $o): bool => $o->target->register === '3' && $o->target->schema === '8' && $o->uuid === null)
			)
			->willReturn($saved);

		$this->assertSame($saved, $this->host($os)->save('request', ['title' => 'Printer', 'secret' => 'x']));
	}//end testNewTicketIsSavedTypedWithMunicipality()

	/**
	 * An update keeps its uuid and does not take the municipality again.
	 *
	 * @return void
	 */
	public function testUpdateKeepsUuidWithoutMunicipality(): void {
		$os = $this->createMock(ObjectServiceInterface::class);
		$os->expects($this->once())
			->method('saveObject')
			->with(
				['title' => 'Printer', 'ticketType' => 'request'],
				$this->callback(static fn (ObjectSaveOptions $o): bool => $o->uuid === 'u-1')
			)
			->willReturn($this->createMock(ObjectEntityInterface::class));

		$this->host($os)->save('request', ['title' => 'Printer'], 'u-1');
	}//end testUpdateKeepsUuidWithoutMunicipality()

	/**
	 * An unconfigured app refuses to save.
	 *
	 * @return void
	 */
	public function testUnconfiguredRefuses(): void {
		$os = $this->createMock(ObjectServiceInterface::class);
		$os->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->host($os, configured: false)->save('request', []);
	}//end testUnconfiguredRefuses()

	/**
	 * A payload that fails the facet check is not saved.
	 *
	 * @return void
	 */
	public function testFacetFailureSavesNothing(): void {
		$os = $this->createMock(ObjectServiceInterface::class);
		$os->expects($this->never())->method('saveObject');

		$this->expectException(InvalidArgumentException::class);
		$this->host($os, facetsOk: false)->save('complaint', ['title' => 'x']);
	}//end testFacetFailureSavesNothing()
}//end class
