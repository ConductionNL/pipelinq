<?php

/**
 * Coverage tests for CorrespondenceLanguageService: refusals and failures.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\CorrespondenceLanguageService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Pipelinq\Service\CorrespondenceLanguageService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PartyObjectRead::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedEntity::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class CorrespondenceLanguageServiceCoverageTest extends TestCase {
	private IFactory $factory;
	private ObjectServiceInterface $objects;
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->factory = $this->createMock(IFactory::class);
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	private function service(array $values = []): CorrespondenceLanguageService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = '') => ($key === 'default_language' ? 'nl' : $default)
		);
		return new CorrespondenceLanguageService($appConfig, $config, $this->factory, $this->objects, $this->logger);
	}

	private function party(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}

	public function testUnreadableLanguageListFallsBackAndIsLogged(): void {
		$this->factory->method('findAvailableLanguages')->willThrowException(new RuntimeException('no apps dir'));
		$this->logger->expects($this->once())->method('warning')->with(
			'CorrespondenceLanguageService: could not read the available languages',
			['exception' => 'no apps dir']
		);
		$available = $this->service()->available();
		$this->assertNotEmpty($available);
	}

	public function testResolveEmptyIdIsRefusedWithoutLookup(): void {
		$this->objects->expects($this->never())->method('find');
		$this->assertSame(['status' => 403, 'error' => 'You may not read this party.'], $this->service()->resolve('  '));
	}

	public function testResolveReadsTheParty(): void {
		$this->factory->method('findAvailableLanguages')->willReturn(['nl', 'en']);
		$this->objects->method('find')->willReturn($this->party(['id' => 'p1', 'correspondenceLanguage' => 'en']));
		$answer = $this->service()->resolve('p1');
		$this->assertSame(200, $answer['status']);
		$this->assertSame('en', $answer['language']);
		$this->assertSame(CorrespondenceLanguageService::RULE_PARTY, $answer['rule']);
	}

	public function testSetPreferenceOnUnreadablePartyIsRefused(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('forbidden'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->assertSame(403, $this->service()->setPreference('p1', 'en')['status']);
	}

	public function testSetPreferenceSaveFailureIsLoggedAs500(): void {
		$this->factory->method('findAvailableLanguages')->willReturn(['nl', 'en']);
		$this->objects->method('find')->willReturn($this->party(['id' => 'p1']));
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('error')->with(
			'CorrespondenceLanguageService: the preference could not be saved',
			['party' => 'p1', 'exception' => 'disk full']
		);
		$answer = $this->service(['client_schema' => 'sch-client'])->setPreference('p1', 'en');
		$this->assertSame(['status' => 500, 'error' => 'The correspondence language could not be saved.'], $answer);
	}

	public function testSetPreferenceWithoutClientSchemaIsNotSavedAndIsLogged(): void {
		$this->factory->method('findAvailableLanguages')->willReturn(['nl', 'en']);
		$this->objects->method('find')->willReturn($this->party(['id' => 'p1']));
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('error')->with(
			'CorrespondenceLanguageService: the preference could not be saved',
			['party' => 'p1', 'exception' => 'The client schema is not configured.']
		);
		$answer = $this->service()->setPreference('p1', 'en');
		$this->assertSame(['status' => 500, 'error' => 'The correspondence language could not be saved.'], $answer);
	}
}//end class
