<?php

/**
 * Unit tests for the messaging contact reader contract and its wiring.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\MessagingContactReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\MessagingServiceInterface;
use OCA\Pipelinq\Service\ContractBindings;
use OCA\Pipelinq\Service\MessagingService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The messaging service is the contact reader, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class MessagingContactReaderBindingTest extends TestCase {

	/**
	 * The send contract includes the contact reader, so the service implements both.
	 *
	 * @return void
	 */
	public function testTheMessagingServiceIsTheContactReader(): void {
		$this->assertTrue(is_subclass_of(MessagingServiceInterface::class, MessagingContactReaderInterface::class));
		$this->assertTrue(is_subclass_of(MessagingService::class, MessagingContactReaderInterface::class));
	}//end testTheMessagingServiceIsTheContactReader()

	/**
	 * ContractBindings aliases the contact reader to the messaging service.
	 *
	 * @return void
	 */
	public function testTheContactReaderIsAliasedToTheMessagingService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(MessagingService::class, ($aliases[MessagingContactReaderInterface::class] ?? null));
	}//end testTheContactReaderIsAliasedToTheMessagingService()
}//end class
