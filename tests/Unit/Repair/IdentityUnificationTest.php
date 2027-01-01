<?php

/**
 * Unit tests for IdentityUnification.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Repair\IdentityUnification;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * IdentityUnification resolves clients and contacts, then re-keys the clients' moments.
 */
final class IdentityUnificationTest extends TestCase {
	public function testOneRunLinksAndRekeys(): void {
		$service = new FakeIdentityObjectService();
		$service->rows = [
			'client-s' => [['id' => 'c1']],
			'contact-s' => [['id' => 'k1', 'contactsUid' => 'u-k']],
			'ticket-s' => [['id' => 'm1', 'client' => 'c1']],
		];
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default='') => ['client_schema' => 'client-s', 'contact_schema' => 'contact-s'][$key] ?? $default
		);
		$tickets = $this->createStub(TicketServiceInterface::class);
		$tickets->method('getSchemaId')->willReturn('ticket-s');
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no contacts'));
		$vcards = $this->createStub(ContactVcardServiceInterface::class);
		$vcards->method('syncToContacts')->willReturn('u-c');

		$unification = new IdentityUnification(
			appConfig: $appConfig,
			contactVcardService: $vcards,
			container: $container,
			ticketService: $tickets,
			logger: $this->createStub(LoggerInterface::class)
		);
		$result = $unification->migrate(objectService: $service, register: 'r');

		self::assertSame(1, $result['clientsLinked']);
		self::assertSame(0, $result['contactsLinked']);
		self::assertSame(1, $result['skipped']);
		self::assertSame(1, $result['momentsRekeyed']);
		self::assertSame('u-c', $result['auditMap']['c1']);
		self::assertSame([['r', 'ticket-s', 'm1', ['id' => 'm1', 'client' => 'c1', 'contactsUid' => 'u-c']]], $service->saved);
	}//end testOneRunLinksAndRekeys()
}//end class
