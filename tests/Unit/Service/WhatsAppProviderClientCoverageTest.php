<?php

/**
 * Coverage tests for WhatsAppProviderClient template listing and message ids.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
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

use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCA\Pipelinq\Service\WhatsAppProviderClient;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Templates come from the response's data list; the message id is read from
 * whichever field the provider answers it in.
 */
#[CoversClass(\OCA\Pipelinq\Service\WhatsAppProviderClient::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Provider\MessageDispatchTrait::class)]
class WhatsAppProviderClientCoverageTest extends TestCase {

	/**
	 * The leaf stub.
	 *
	 * @var MessageDispatchProvider
	 */
	private MessageDispatchProvider $leaf;

	/**
	 * A client over a container that resolves the leaf stub.
	 *
	 * @param array<string,mixed> $response The provider response the leaf answers.
	 *
	 * @return WhatsAppProviderClient
	 */
	private function client(array $response): WhatsAppProviderClient {
		$this->leaf = new MessageDispatchProvider();
		$this->leaf->nextResult = ['status' => 'sent', 'response' => $response];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->leaf);

		return new WhatsAppProviderClient($container, new NullLogger());
	}//end client()

	/**
	 * Templates are the response's data list; anything else is none.
	 *
	 * @return void
	 */
	public function testListTemplatesReadsTheDataList(): void {
		$provider = ['sourceId' => 'whatsapp-cloud-api'];
		$templates = [['name' => 'welcome', 'status' => 'APPROVED']];

		self::assertSame($templates, $this->client(['data' => $templates])->listTemplates($provider));
		self::assertSame('whatsapp-cloud-api', $this->leaf->calls[0]['source']);
		self::assertSame([], $this->client(['data' => 'none'])->listTemplates($provider));
	}//end testListTemplatesReadsTheDataList()

	/**
	 * The message id falls back to externalMessageId, then id.
	 *
	 * @return void
	 */
	public function testMessageIdFallbacks(): void {
		$provider = ['sourceId' => 'whatsapp-cloud-api'];
		$send = fn (array $response): string => $this->client($response)->sendTemplate(
			channelProvider: $provider,
			send: ['phoneNumber' => '+31611111111', 'templateName' => 'welcome', 'language' => 'nl', 'parameters' => []],
		)['externalMessageId'];

		self::assertSame('ext-1', $send(['messages' => [['status' => 'x']], 'externalMessageId' => 'ext-1']));
		self::assertSame('id-2', $send(['id' => 'id-2']));
		self::assertSame('', $send([]));
	}//end testMessageIdFallbacks()
}//end class
