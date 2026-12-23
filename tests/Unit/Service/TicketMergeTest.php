<?php

/**
 * Unit tests for TicketService::merge().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A partial write onto a stored ticket keeps the rest of it.
 */
class TicketMergeTest extends TestCase {

	/**
	 * A TicketService over an object service holding one ticket.
	 *
	 * @param array<string, mixed>|null $stored The stored ticket, or null.
	 * @param array<int, mixed>         $saved  Receives the saveObject arguments.
	 *
	 * @return TicketService
	 */
	private function service(?array $stored, array &$saved): TicketService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => match ($key) {
				'register' => '5',
				'ticket_schema' => '9',
				default => '',
			}
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$entity  = null;
		if ($stored !== null) {
			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn($stored);
		}

		$objects->method('find')->willReturn($entity);
		$objects->method('saveObject')->willReturnCallback(
			function (...$args) use (&$saved): ObjectEntityInterface {
				$saved = [
					'object' => $args[0],
					'uuid'   => $args[4],
					'_rbac'  => $args[5],
				];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		return new TicketService($appConfig, new NullLogger(), $objects, $this->createMock(McpAnswer::class));
	}//end service()

	/**
	 * The stored direction survives a write of other fields, so a contact
	 * moment is not refused for missing it.
	 *
	 * @return void
	 */
	public function testKeepsStoredFieldsAndOverlaysNewOnes(): void {
		$saved   = [];
		$service = $this->service(
			['ticketType' => 'interaction', 'direction' => 'inbound', 'title' => 'Call', 'transcriptStatusReason' => 'no-agent'],
			$saved
		);

		$service->merge(uuid: 'cm-1', fields: ['transcriptStatus' => 'done', 'transcriptStatusReason' => null], asSystem: true);

		$object = $saved['object'];
		$this->assertSame('inbound', $object['direction']);
		$this->assertSame('Call', $object['title']);
		$this->assertSame('done', $object['transcriptStatus']);
		$this->assertArrayNotHasKey('transcriptStatusReason', $object, 'a null field is removed');
		$this->assertSame('cm-1', $saved['uuid']);
		$this->assertFalse($saved['_rbac']);
	}//end testKeepsStoredFieldsAndOverlaysNewOnes()

	/**
	 * A user write keeps OpenRegister's checks on.
	 *
	 * @return void
	 */
	public function testUserWriteKeepsRbac(): void {
		$saved   = [];
		$service = $this->service(['ticketType' => 'interaction', 'direction' => 'inbound'], $saved);

		$service->merge(uuid: 'cm-1', fields: ['callSummary' => 'Asked about a bin pass.']);

		$this->assertTrue($saved['_rbac']);
		$this->assertSame('Asked about a bin pass.', $saved['object']['callSummary']);
	}//end testUserWriteKeepsRbac()

	/**
	 * A ticket that does not resolve is refused, not created.
	 *
	 * @return void
	 */
	public function testMissingTicketIsRefused(): void {
		$saved   = [];
		$service = $this->service(null, $saved);

		$this->expectException(RuntimeException::class);
		$service->merge(uuid: 'cm-404', fields: ['callSummary' => 'x']);
	}//end testMissingTicketIsRefused()
}//end class
