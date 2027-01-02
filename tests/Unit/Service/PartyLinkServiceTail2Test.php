<?php

/**
 * PartyLinkService: missing input, an unconfigured surface and ending a link.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\PartyKindRegistryService;
use OCA\Pipelinq\Service\PartyLinkService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * The refusals and the end() path of the party link writer.
 */
#[CoversClass(\OCA\Pipelinq\Service\PartyLinkService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\ValidationRefusal::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedEntity::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PartyLinkServiceTail2Test extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The registry.
	 *
	 * @var PartyKindRegistryService&MockObject
	 */
	private PartyKindRegistryService&MockObject $registry;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->registry = $this->createMock(PartyKindRegistryService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A blank record type, record or party is a 400 before the registry is asked.
	 *
	 * @return void
	 */
	public function testLinkWithMissingInputIs400(): void {
		$this->registry->expects($this->never())->method('mayLink');
		$service = $this->service();

		foreach ([[' ', 'r1', 'p1'], ['app:s:t', '', 'p1'], ['app:s:t', 'r1', '  ']] as [$type, $record, $party]) {
			$this->assertSame(
				['status' => 400, 'error' => 'A record type, a record and a party are required.'],
				$service->link(recordType: $type, recordId: $record, party: $party, kind: 'k')
			);
		}
	}//end testLinkWithMissingInputIs400()

	/**
	 * An allowed link on an unconfigured surface is a logged 500 with a worded error.
	 *
	 * @return void
	 */
	public function testLinkOnUnconfiguredSurfaceIs500(): void {
		$this->registry->method('mayLink')->willReturn(['allowed' => true]);
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning')
			->with('PartyLinkService: the party link surface is not configured');

		$result = $this->service(config: ['register' => 'r'])->link(recordType: 'app:s:t', recordId: 'r1', party: 'p1', kind: 'k');

		$this->assertSame(['status' => 500, 'error' => 'The party link could not be saved.'], $result);
	}//end testLinkOnUnconfiguredSurfaceIs500()

	/**
	 * Ending needs a link id.
	 *
	 * @return void
	 */
	public function testEndWithoutIdIs400(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertSame(['status' => 400, 'error' => 'A party link is required.'], $this->service()->end(linkId: '  '));
	}//end testEndWithoutIdIs400()

	/**
	 * An unreadable link is a 404, logged at debug.
	 *
	 * @return void
	 */
	public function testEndOfUnreadableLinkIs404(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('debug')
			->with('PartyLinkService: the link could not be read', ['uuid' => 'l1', 'exception' => 'gone']);
		$this->objects->expects($this->never())->method('saveObject');

		$this->assertSame(['status' => 404, 'error' => 'That party link could not be read.'], $this->service()->end(linkId: ' l1 '));
	}//end testEndOfUnreadableLinkIs404()

	/**
	 * Ending stamps validUntil today and saves the link under its uuid.
	 *
	 * @return void
	 */
	public function testEndStampsValidUntilAndSaves(): void {
		$this->objects->expects($this->once())->method('find')->with('l1')->willReturn($this->entity(data: ['party' => 'p1', 'kind' => 'k']));
		$today = (new DateTimeImmutable('today'))->format('Y-m-d');
		$this->objects->expects($this->once())->method('saveObject')->with(
			['party' => 'p1', 'kind' => 'k', 'validUntil' => $today],
			$this->callback(static fn (ObjectSaveOptions $o): bool => $o->uuid === 'l1' && $o->target->register === 'r' && $o->target->schema === 's')
		)->willReturn($this->entity([]));

		$result = $this->service()->end(linkId: 'l1');

		$this->assertSame(['status' => 200, 'partyLink' => ['party' => 'p1', 'kind' => 'k', 'validUntil' => $today]], $result);
	}//end testEndStampsValidUntilAndSaves()

	/**
	 * A link failing its schema on end is a 422 carrying OpenRegister's message.
	 *
	 * @return void
	 */
	public function testEndRefusedBySchemaIs422(): void {
		$this->objects->method('find')->willReturn($this->entity(['party' => 'p1']));
		$this->objects->method('saveObject')->willThrowException(new ValidationException('validUntil is invalid'));
		$this->logger->expects($this->once())->method('error')
			->with('PartyLinkService: the party link could not be saved', ['exception' => 'validUntil is invalid']);

		$this->assertSame(['status' => 422, 'error' => 'validUntil is invalid'], $this->service()->end(linkId: 'l1'));
	}//end testEndRefusedBySchemaIs422()

	/**
	 * A written link answers 201 with the uuid it landed under, which is what
	 * DELETE /api/party-links/{linkId} takes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-kind-declared-single-shall-refuse-a-second-holder-on-one-record-req-pkr-005
	 */
	public function testLinkAnswersWithTheSavedUuid(): void {
		$this->registry->method('mayLink')->willReturn(['allowed' => true, 'reason' => '']);
		$saved = $this->entity([]);
		$saved->method('getUuid')->willReturn('link-uuid-1');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($saved);

		$result = $this->service()->link(recordType: 'app:case:t', recordId: 'rec-1', party: ' p1 ', kind: 'aanvrager');

		$this->assertSame(201, $result['status']);
		$this->assertSame(
			[
				'id'         => 'link-uuid-1',
				'party'      => 'p1',
				'kind'       => 'aanvrager',
				'recordType' => 'app:case:t',
				'recordId'   => 'rec-1',
				'validFrom'  => (new DateTimeImmutable('today'))->format('Y-m-d'),
			],
			$result['partyLink']
		);
	}//end testLinkAnswersWithTheSavedUuid()

	/**
	 * Every link an import lands carries its uuid; a row whose write failed is not listed.
	 *
	 * @return void
	 */
	public function testImportListsEachLandedLinkWithItsUuid(): void {
		$this->registry->method('judgeBatch')->willReturn(
			['accepted' => [['party' => 'p1', 'kind' => 'k'], ['party' => 'p2', 'kind' => 'k']], 'refused' => []]
		);
		$first = $this->entity([]);
		$first->method('getUuid')->willReturn('link-a');
		$this->objects->method('saveObject')->willReturnOnConsecutiveCalls(
			$first,
			$this->throwException(new RuntimeException('down'))
		);

		$result = $this->service()->import(recordType: 'app:case:t', recordId: 'rec-1', rows: []);

		$this->assertSame(200, $result['status']);
		$this->assertCount(1, $result['linked']);
		$this->assertSame('link-a', $result['linked'][0]['id']);
		$this->assertSame('p1', $result['linked'][0]['party']);
	}//end testImportListsEachLandedLinkWithItsUuid()

	/**
	 * A stored entity serialising to the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * Build the service.
	 *
	 * @param array<string, string>|null $config The app config.
	 *
	 * @return PartyLinkService
	 */
	private function service(?array $config = null): PartyLinkService {
		$config = ($config ?? ['register' => 'r', 'partyLink_schema' => 's']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new PartyLinkService(
			appConfig: $appConfig,
			objectService: $this->objects,
			registry: $this->registry,
			logger: $this->logger,
		);
	}//end service()
}//end class
