<?php

/**
 * Unit tests for the order of a curated ticket write: validate, authorize, act.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A curated ticket write checks its arguments before the register's authorization, and the
 * authorization before the write.
 *
 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#scenario-curated-writes-validate-then-authorize-then-act
 */
class TicketWriteOrderTest extends TestCase {

	/**
	 * The object service double, whose every write the register would refuse.
	 *
	 * @var ObjectServiceInterface
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * Build the service over a configured app and a register that refuses every write.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->objectService->method('saveObject')->willThrowException(new \Exception('permission denied'));
	}//end setUp()

	/**
	 * Build the service under test with the register and ticket schema configured.
	 *
	 * @return TicketService
	 */
	private function buildService(): TicketService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = ''): string {
				$values = ['register' => 'reg-1', 'ticket_schema' => 'sch-ticket'];
				return $values[$key] ?? $default;
			}
		);

		return new TicketService(
			appConfig: $appConfig,
			logger: new NullLogger(),
			objectService: $this->objectService,
			mcp: new McpAnswer(logger: new NullLogger()),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end buildService()

	/**
	 * A create with an unsupported subtype is invalid even though the register would refuse it too.
	 *
	 * @return void
	 */
	public function testAnInvalidCreateIsInvalidArgumentsNotForbidden(): void {
		$result = $this->buildService()->createTicket(ticketType: 'contactmoment', title: 'Call');

		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']['code']);
	}//end testAnInvalidCreateIsInvalidArgumentsNotForbidden()

	/**
	 * An update that sets a status is invalid even though the register would refuse it too.
	 *
	 * @return void
	 */
	public function testAnInvalidUpdateIsInvalidArgumentsNotForbidden(): void {
		$result = $this->buildService()->updateTicket(id: '00000000-0000-0000-0000-000000000000', title: 'x', status: 'closed');

		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']['code']);
	}//end testAnInvalidUpdateIsInvalidArgumentsNotForbidden()

	/**
	 * A valid create reaches the register, which refuses it as forbidden, and nothing is saved.
	 *
	 * @return void
	 */
	public function testAValidCreateTheRegisterRefusesIsForbidden(): void {
		$result = $this->buildService()->createTicket(ticketType: 'complaint', title: 'Noise');

		$this->assertSame(expected: 'forbidden', actual: $result['error']['code']);
		$this->assertArrayNotHasKey(key: 'ticketId', array: $result);
	}//end testAValidCreateTheRegisterRefusesIsForbidden()

}//end class
