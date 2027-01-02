<?php

/**
 * Unit tests for DeceasedContactCheck.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Consent
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Consent;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\Consent\DeceasedContactCheck;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A contact with a date of death reads as deceased; anything unreadable does not.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class DeceasedContactCheckTest extends TestCase {
	/**
	 * Mock object service.
	 *
	 * @var ObjectServiceInterface
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * String settings the app config answers.
	 *
	 * @var array<string,string>
	 */
	private array $config = ['register' => 'pipelinq', 'contact_schema' => 'contact'];

	/**
	 * Wire the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * The check under test.
	 *
	 * @return DeceasedContactCheck
	 */
	private function check(): DeceasedContactCheck {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		return new DeceasedContactCheck($appConfig, $this->objectService, new RegisterResolverService($appConfig));
	}//end check()

	/**
	 * An entity whose jsonSerialize gives the data.
	 *
	 * @param array<string,mixed> $data The contact data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function contact(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end contact()

	/**
	 * A contact with deceasedOn is deceased, read from the configured register and schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testContactWithADateOfDeathIsDeceased(): void {
		$this->objectService->expects(self::once())->method('find')->with(
			'c-1',
			self::callback(static fn (ObjectFindOptions $o): bool => $o->register === 'pipelinq' && $o->schema === 'contact')
		)->willReturn($this->contact(['id' => 'c-1', 'deceasedOn' => '2026-12-01']));

		self::assertTrue($this->check()->isDeceased('c-1'));
	}//end testContactWithADateOfDeathIsDeceased()

	/**
	 * A living, missing or unreadable contact is not deceased.
	 *
	 * @return void
	 */
	public function testLivingMissingOrUnreadableContactIsNotDeceased(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntityInterface => match ($id) {
				'alive' => $this->contact(['id' => 'alive', 'deceasedOn' => '']),
				'broken' => throw new RuntimeException('db down'),
				default => null,
			}
		);

		self::assertFalse($this->check()->isDeceased('alive'));
		self::assertFalse($this->check()->isDeceased('gone'));
		self::assertFalse($this->check()->isDeceased('broken'));
	}//end testLivingMissingOrUnreadableContactIsNotDeceased()

	/**
	 * Without a contact schema, or without an id, nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutSchemaOrIdNothingIsRead(): void {
		$this->objectService->expects(self::never())->method('find');

		self::assertFalse($this->check()->isDeceased(''));
		$this->config['contact_schema'] = '';
		self::assertFalse($this->check()->isDeceased('c-1'));
	}//end testWithoutSchemaOrIdNothingIsRead()
}//end class
