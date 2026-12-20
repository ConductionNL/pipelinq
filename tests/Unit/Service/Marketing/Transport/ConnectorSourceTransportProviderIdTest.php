<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport;

use OCA\Pipelinq\Service\Marketing\Transport\ConnectorSourceTransport;
use OCA\Pipelinq\Tests\Unit\Support\FakeSlugResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use stdClass;

/**
 * The provider message id is read from an array result, an object result or a bare string, first key that holds one wins.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-provider-transport-never-carries-a-credential
 */
class ConnectorSourceTransportProviderIdTest extends TestCase {

	/**
	 * The private reader, called on a transport.
	 *
	 * @param mixed $result A decoded connector result.
	 *
	 * @return string|null
	 */
	private function providerId(mixed $result): ?string {
		$transport = new ConnectorSourceTransport(
			container: $this->createMock(originalClassName: ContainerInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			connectorRegister: FakeSlugResolver::connectorRegister(),
			connectorSourceId: 'oc-1',
			provider: 'sendgrid'
		);
		$method    = new ReflectionMethod(objectOrMethod: $transport, method: 'extractProviderId');

		return $method->invoke($transport, $result);
	}//end providerId()

	/**
	 * Array and object results answer the first non-empty scalar key, in the same order.
	 *
	 * @return void
	 */
	public function testArrayAndObjectResultsAnswerTheFirstFilledKey(): void {
		$this->assertSame(expected: 'm-1', actual: $this->providerId(result: ['providerId' => '', 'messageId' => 'm-1', 'id' => 'i-1']));
		$this->assertSame(expected: '42', actual: $this->providerId(result: ['id' => 42]));

		$object = (object) ['id' => ['nested'], 'MessageID' => 'pm-7'];
		$this->assertSame(expected: 'pm-7', actual: $this->providerId(result: $object));
	}//end testArrayAndObjectResultsAnswerTheFirstFilledKey()

	/**
	 * A bare string is the id; empty, null and keyless results have none.
	 *
	 * @return void
	 */
	public function testAStringIsTheIdAndNothingElseHasOne(): void {
		$this->assertSame(expected: 'raw-id', actual: $this->providerId(result: 'raw-id'));
		$this->assertNull(actual: $this->providerId(result: ''));
		$this->assertNull(actual: $this->providerId(result: null));
		$this->assertNull(actual: $this->providerId(result: ['other' => 'x']));
		$this->assertNull(actual: $this->providerId(result: new stdClass()));
	}//end testAStringIsTheIdAndNothingElseHasOne()
}//end class
