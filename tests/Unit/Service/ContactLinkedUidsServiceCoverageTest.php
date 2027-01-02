<?php

/**
 * Coverage tests for ContactLinkedUidsService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ContactLinkedUidsService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for collecting the Contacts-app UIDs linked to clients and contacts.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactLinkedUidsService::class)]
#[CoversTrait(\OCA\Pipelinq\Util\ResultToArray::class)]
#[CoversTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ContactLinkedUidsServiceCoverageTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var ObjectServiceInterface&MockObject */
	private ObjectServiceInterface $objectService;

	/**
	 * Build the service with the given app config.
	 *
	 * @param array<string, string> $config App-config values.
	 *
	 * @return ContactLinkedUidsService
	 */
	private function service(array $config): ContactLinkedUidsService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);

		return new ContactLinkedUidsService($appConfig, $this->logger, $this->objectService, new RegisterResolverService($appConfig));
	}

	public function testAnUnconfiguredRegisterReturnsNothingAndWarns(): void {
		$service = $this->service([]);
		$this->objectService->expects($this->never())->method('findAll');
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame([], $service->getLinkedContactsUids());
	}

	public function testUidsAreCollectedFromClientsThenContacts(): void {
		$service = $this->service(['register' => 'r1', 'client_schema' => 's-client', 'contact_schema' => 's-contact']);

		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['contactsUid' => 'uid-entity']);

		$this->objectService->expects($this->exactly(2))->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				's-client' => [['contactsUid' => 'uid-client'], ['contactsUid' => ''], ['name' => 'x'], 'scalar'],
				's-contact' => [$entity],
			}
		);

		$this->assertSame(['uid-client', 'uid-entity'], $service->getLinkedContactsUids());
	}

	public function testATypeWithoutSchemaIsSkipped(): void {
		$service = $this->service(['register' => 'r1', 'contact_schema' => 's-contact']);
		$this->objectService->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'r1', 'schema' => 's-contact'], 'limit' => 500])
			->willReturn([['contactsUid' => 'u1']]);

		$this->assertSame(['u1'], $service->getLinkedContactsUids());
	}

	public function testAFailingTypeIsLoggedAndTheOtherStillCounts(): void {
		$service = $this->service(['register' => 'r1', 'client_schema' => 's-client', 'contact_schema' => 's-contact']);
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $config): array {
				if ($config['filters']['schema'] === 's-client') {
					throw new \RuntimeException('boom');
				}

				return [['contactsUid' => 'u2']];
			}
		);
		$this->logger->expects($this->once())->method('debug')
			->with('Pipelinq: Failed to fetch linked UIDs for client', ['exception' => 'boom']);

		$this->assertSame(['u2'], $service->getLinkedContactsUids());
	}
}
