<?php

/**
 * Unit tests for ContactAddressLookup.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ContactAddressLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The address of a contact on a channel: guards, the contact-then-client lookup and a failed read.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContactAddressLookup::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class ContactAddressLookupTest extends TestCase {

	/**
	 * A lookup over an object service whose find answers from the given rows per schema.
	 *
	 * @param array<string, mixed>                $rows   Rows by schema slug, or "throw".
	 * @param LoggerInterface|null                $logger The logger.
	 * @param array<int, string>                  $calls  The schemas searched, by reference.
	 *
	 * @return ContactAddressLookup
	 */
	private function lookup(array $rows, ?LoggerInterface $logger = null, array &$calls = []): ContactAddressLookup {
		$objects = new class($rows, $calls) {
			/**
			 * @param array<string, mixed>                $rows  Rows by schema.
			 * @param array<int, string>                  $calls The schemas searched.
			 */
			public function __construct(private array $rows, private array &$calls) {
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, $options): ?array {
				$this->calls[] = $options->schema;
				if (($this->rows[$options->schema] ?? null) === 'throw') {
					throw new RuntimeException('not found');
				}

				return $this->rows[$options->schema] ?? null;
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('');

		return new ContactAddressLookup(
			container: $container,
			appConfig: $config,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end lookup()

	/**
	 * An empty id has no address; an email-address id answers only on the email channel.
	 *
	 * @return void
	 */
	public function testEmptyIdAndEmailAddressIds(): void {
		$lookup = $this->lookup(rows: []);

		$this->assertSame(expected: '', actual: $lookup->addressFor(contactId: '  ', channel: 'email'));
		$this->assertSame(expected: 'jan@example.nl', actual: $lookup->addressFor(contactId: 'Jan@Example.nl', channel: 'email'));
		$this->assertSame(expected: '', actual: $lookup->addressFor(contactId: 'jan@example.nl', channel: 'sms'));
	}//end testEmptyIdAndEmailAddressIds()

	/**
	 * A contact missing from both schemas has no address; a failed read is logged and the client schema is tried next.
	 *
	 * @return void
	 */
	public function testAFailedReadFallsThroughToTheClient(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('ContactAddressLookup: not found in contact', ['contactId' => 'c-1']);
		$calls  = [];
		$lookup = $this->lookup(rows: ['contact' => 'throw'], logger: $logger, calls: $calls);

		$this->assertSame(expected: '', actual: $lookup->addressFor(contactId: 'c-1', channel: 'sms'));
		$this->assertSame(expected: ['contact', 'client'], actual: $calls);
	}//end testAFailedReadFallsThroughToTheClient()
}//end class
