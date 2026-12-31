<?php

/**
 * Unit tests for the history SlaPolicyController writes on every save.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Controller\SlaPolicyController;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Controller\SlaPolicyController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyChange::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyHistory::class)]
class SlaPolicyControllerHistoryTest extends TestCase {

	/**
	 * The object the controller handed to saveObject().
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $savedObject = null;

	/**
	 * A controller over a stored policy, with Anouk Bakker signed in (or nobody).
	 *
	 * @param array<string, mixed>      $params The request parameters.
	 * @param array<string, mixed>|null $stored The stored policy, or null when there is none.
	 * @param bool                      $signedIn Whether a user is signed in.
	 *
	 * @return SlaPolicyController The controller.
	 */
	private function controller(array $params, ?array $stored, bool $signedIn=true): SlaPolicyController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				'sla_register' => 'sla',
				'sla_policy_schema' => 'policy',
				default => $default,
			}
		);

		$objectService = $this->createMock(originalClassName: ObjectService::class);
		if ($stored === null) {
			$objectService->method('find')->willThrowException(new \RuntimeException('not found'));
		} else {
			$existing = $this->createMock(originalClassName: ObjectEntityInterface::class);
			$existing->method('getObject')->willReturn($stored);
			$objectService->method('find')->willReturn($existing);
		}

		$saved = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$saved->method('getObject')->willReturn([]);
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed ...$args) use ($saved): ObjectEntityInterface {
				$this->savedObject = $args[0];
				return $saved;
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(ObjectService::class)->willReturn($objectService);

		$userSession = $this->createMock(originalClassName: IUserSession::class);
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('anouk');
			$user->method('getDisplayName')->willReturn('Anouk Bakker');
			$userSession->method('getUser')->willReturn($user);
		}

		return new SlaPolicyController(
			request: $request,
			container: $container,
			appConfig: $appConfig,
			userSession: $userSession,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()

	/**
	 * An update appends one entry after the stored history: who, why and what changed.
	 *
	 * @return void
	 */
	public function testUpdateRecordsWhatChangedAndWhy(): void {
		$stored = [
			'name'    => 'Standaard',
			'targets' => [['kind' => 'resolution', 'duration' => 'PT40H', 'calendar' => 'business-hours']],
			'history' => [['at' => '2026-06-03T10:00:00+00:00', 'actor' => 'anouk']],
		];
		$params = [
			'name'          => 'Standaard',
			'targets'       => [['kind' => 'resolution', 'duration' => 'PT32H', 'calendar' => 'business-hours']],
			'justification' => 'Nieuwe servicenormen',
			'history'       => [['at' => 'forged']],
		];

		$response = $this->controller(params: $params, stored: $stored)->update(id: 'pol-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$history = $this->savedObject['history'];
		$this->assertCount(expectedCount: 2, haystack: $history);
		$this->assertSame(expected: '2026-06-03T10:00:00+00:00', actual: $history[0]['at']);
		$this->assertSame(expected: 'anouk', actual: $history[1]['actor']);
		$this->assertSame(expected: 'Anouk Bakker', actual: $history[1]['actorName']);
		$this->assertSame(expected: 'Nieuwe servicenormen', actual: $history[1]['justification']);
		$this->assertSame(expected: [['field' => 'resolution', 'from' => 'PT40H', 'to' => 'PT32H']], actual: $history[1]['changes']);
	}//end testUpdateRecordsWhatChangedAndWhy()

	/**
	 * A create starts the history with one entry, and a sent history is dropped.
	 *
	 * @return void
	 */
	public function testCreateStartsTheHistory(): void {
		$params = [
			'name'          => 'Urgent',
			'targets'       => [['kind' => 'resolution', 'duration' => 'PT8H', 'calendar' => 'business-hours']],
			'justification' => 'Nieuw beleid',
			'history'       => [['at' => 'forged'], ['at' => 'forged']],
		];

		$response = $this->controller(params: $params, stored: null, signedIn: false)->create();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$history = $this->savedObject['history'];
		$this->assertCount(expectedCount: 1, haystack: $history);
		$this->assertSame(expected: 'system', actual: $history[0]['actor']);
		$this->assertSame(
			expected: [
				['field' => 'name', 'from' => '', 'to' => 'Urgent'],
				['field' => 'resolution', 'from' => '', 'to' => 'PT8H'],
			],
			actual: $history[0]['changes']
		);
	}//end testCreateStartsTheHistory()

	/**
	 * An update of a policy that does not exist yet starts its history.
	 *
	 * @return void
	 */
	public function testUpdateWithoutAStoredPolicyStartsTheHistory(): void {
		$params = ['name' => 'Woo-verzoek', 'justification' => 'Wet open overheid'];

		$this->controller(params: $params, stored: null)->update(id: 'pol-2');

		$this->assertCount(expectedCount: 1, haystack: $this->savedObject['history']);
		$this->assertSame(expected: [['field' => 'name', 'from' => '', 'to' => 'Woo-verzoek']], actual: $this->savedObject['history'][0]['changes']);
	}//end testUpdateWithoutAStoredPolicyStartsTheHistory()
}//end class
