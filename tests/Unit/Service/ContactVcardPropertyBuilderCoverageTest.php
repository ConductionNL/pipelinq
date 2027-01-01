<?php

/**
 * Coverage tests for ContactVcardPropertyBuilder's malformed-input and ORG paths.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Malformed channel entries and the contact ORG lookup.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactVcardPropertyBuilder::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResultToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ContactVcardPropertyBuilderCoverageTest extends TestCase {

	/**
	 * Build the builder.
	 *
	 * @param ObjectServiceInterface|null $objects     ObjectService.
	 * @param string                      $clientSchema Configured client schema.
	 *
	 * @return ContactVcardPropertyBuilder
	 */
	private function builder(?ObjectServiceInterface $objects = null, string $clientSchema = 'client'): ContactVcardPropertyBuilder {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => 'pipelinq', 'client_schema' => $clientSchema][$key] ?? $default
		);

		return new ContactVcardPropertyBuilder($appConfig, ($objects ?? $this->createMock(ObjectServiceInterface::class)));
	}//end builder()

	/**
	 * Non-array lists, non-array entries and empty values are skipped; the flat fields are the fallback.
	 *
	 * @return void
	 */
	public function testMalformedChannelEntriesAreSkipped(): void {
		$props = $this->builder()->buildProperties(
			objData: [
				'name' => 'Jan',
				'emails' => 'jan@example.test',
				'email' => 'jan@example.test',
				'phones' => ['junk', ['value' => ''], ['value' => '+31600000000', 'kind' => 'unknown']],
				'socialProfiles' => 'nope',
			],
			objectType: 'contact'
		);

		$this->assertSame('jan@example.test', $props['EMAIL']);
		$this->assertSame([['value' => '+31600000000']], $props['TEL']);
		$this->assertArrayNotHasKey('X-SOCIALPROFILE', $props);

		$props = $this->builder()->buildProperties(
			objData: [
				'name' => 'Jan',
				'socialProfiles' => ['junk', ['network' => 'mastodon'], ['handle' => '@jan@social.test'], ['url' => 'https://x.test/jan', 'network' => 'x']],
			],
			objectType: 'contact'
		);
		$this->assertSame(
			[['value' => '@jan@social.test'], ['value' => 'https://x.test/jan', 'type' => 'x']],
			$props['X-SOCIALPROFILE']
		);
	}//end testMalformedChannelEntriesAreSkipped()

	/**
	 * A contact's client becomes ORG; a missing name, failing lookup or unconfigured schema leaves it out.
	 *
	 * @return void
	 */
	public function testContactOrgFromClient(): void {
		$client = new ObjectEntity();
		$client->setUuid('cl-1');
		$client->setObject(['name' => 'Acme BV']);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (string|int $id, mixed $options) use ($client) {
				if ($id === 'cl-1') {
					return $client;
				}

				if ($id === 'cl-nameless') {
					$nameless = new ObjectEntity();
					$nameless->setObject(['id' => 'cl-nameless']);
					return $nameless;
				}

				throw new RuntimeException('not found');
			}
		);

		$builder = $this->builder(objects: $objects);
		$this->assertSame('Acme BV', $builder->buildProperties(objData: ['name' => 'Jan', 'client' => 'cl-1'], objectType: 'contact')['ORG']);
		$this->assertArrayNotHasKey('ORG', $builder->buildProperties(objData: ['name' => 'Jan', 'client' => 'cl-nameless'], objectType: 'contact'));
		$this->assertArrayNotHasKey('ORG', $builder->buildProperties(objData: ['name' => 'Jan', 'client' => 'cl-gone'], objectType: 'contact'));

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$this->assertArrayNotHasKey(
			'ORG',
			$this->builder(objects: $objects, clientSchema: '')->buildProperties(objData: ['name' => 'Jan', 'client' => 'cl-1'], objectType: 'contact')
		);
	}//end testContactOrgFromClient()
}//end class
