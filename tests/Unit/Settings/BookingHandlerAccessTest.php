<?php

/**
 * The handler of an appointment booking can read and update it.
 *
 * Merges the real monolith and the real register.d fragments through
 * ConfigFileLoaderService and reads the booking's authorization block as the
 * install imports it, then runs the handler rule through OpenRegister's own
 * ConditionMatcher when a checkout is at hand.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/booking-handler-reads-own-booking/specs/register-access/spec.md#requirement-the-handler-of-a-booking-reads-and-updates-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The booking handler rule in the merged register configuration.
 */
class BookingHandlerAccessTest extends TestCase {
	private const RULE = [
		'group' => 'authenticated',
		'match' => ['assignee' => '$userId'],
	];

	/**
	 * The register configuration as the install merges it.
	 *
	 * @return array<string, mixed>
	 */
	private function merged(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		return (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
	}//end merged()

	/**
	 * The pipelinq register's staff block, which the booking followed before.
	 *
	 * @return array<string, mixed>
	 */
	private function registerBlock(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/99-zzz-register-access-registers.json';
		$data = json_decode((string)file_get_contents($file), true);

		return $data['components']['registers']['pipelinq']['authorization'];
	}//end registerBlock()

	/**
	 * Read and update admit the handler beside the staff.
	 *
	 * @return void
	 */
	public function testReadAndUpdateAdmitTheHandler(): void {
		$block = $this->merged()['components']['schemas']['appointmentBooking']['authorization'];
		$staff = $this->registerBlock();
		foreach (['read', 'update'] as $verb) {
			$this->assertSame(expected: array_merge($staff[$verb], [self::RULE]), actual: $block[$verb], message: $verb);
		}
	}//end testReadAndUpdateAdmitTheHandler()

	/**
	 * Create, delete and export stay exactly with the staff.
	 *
	 * @return void
	 */
	public function testOtherVerbsStayWithTheStaff(): void {
		$block = $this->merged()['components']['schemas']['appointmentBooking']['authorization'];
		$staff = $this->registerBlock();
		foreach (['create', 'delete', 'export'] as $verb) {
			$this->assertSame(expected: $staff[$verb], actual: $block[$verb], message: $verb);
		}

		$this->assertSame(expected: array_keys($staff), actual: array_keys($block));
	}//end testOtherVerbsStayWithTheStaff()

	/**
	 * The field the rule reads is a single Nextcloud user.
	 *
	 * @return void
	 */
	public function testAssigneeIsAUser(): void {
		$property = $this->merged()['components']['schemas']['appointmentBooking']['properties']['assignee'];
		$this->assertSame(expected: 'string', actual: $property['type']);
		$this->assertSame(expected: 'user', actual: $property['format']);
	}//end testAssigneeIsAUser()

	/**
	 * OpenRegister admits the handler, and only while they are the handler.
	 *
	 * @return void
	 */
	public function testOpenRegisterAdmitsOnlyTheHandler(): void {
		$matcher = $this->openRegisterMatcher(uid: 'sanne');
		if ($matcher === null) {
			$this->markTestSkipped(message: 'No OpenRegister checkout with ConditionMatcher found (set OPENREGISTER_PATH).');
		}

		$match = self::RULE['match'];
		$this->assertTrue(condition: $matcher->objectMatchesConditions(['assignee' => 'sanne'], $match));
		$this->assertFalse(condition: $matcher->objectMatchesConditions(['assignee' => 'yusuf'], $match));
		$this->assertFalse(condition: $matcher->objectMatchesConditions(['assignee' => null], $match));
		$this->assertFalse(condition: $matcher->objectMatchesConditions([], $match));
	}//end testOpenRegisterAdmitsOnlyTheHandler()

	/**
	 * The real OpenRegister condition matcher for a signed-in user, loaded from a checkout.
	 *
	 * @param string $uid The signed-in user.
	 *
	 * @return object|null The matcher, or null when no checkout is found.
	 */
	private function openRegisterMatcher(string $uid): ?object {
		$prefix = 'OCA\\OpenRegister\\';
		$root = (string)getenv('OPENREGISTER_PATH');
		if ($root === '') {
			$root = dirname(__DIR__, 4).'/openregister';
		}

		$dir = $root.'/lib/';
		foreach (['ConditionMatcher', 'ConditionUserResolvers', 'OperatorEvaluator'] as $name) {
			if (is_file($dir.'Service/'.$name.'.php') === false) {
				return null;
			}
		}

		spl_autoload_register(
			static function (string $name) use ($prefix, $dir): void {
				if (str_starts_with($name, $prefix) === true) {
					$file = $dir.str_replace('\\', '/', substr($name, strlen($prefix))).'.php';
					if (is_file($file) === true) {
						require_once $file;
					}
				}
			}
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$users = new ('OCA\\OpenRegister\\Service\\ConditionUserResolvers')($session);
		$evaluator = new ('OCA\\OpenRegister\\Service\\OperatorEvaluator')(new NullLogger());

		return new ('OCA\\OpenRegister\\Service\\ConditionMatcher')(
			$users,
			$this->createMock(originalClassName: ContainerInterface::class),
			$evaluator,
			new NullLogger()
		);
	}//end openRegisterMatcher()
}//end class
