<?php

/**
 * Unit tests for the settings read surface and the endpoints it no longer has.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\SettingsController;
use OCA\Pipelinq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * GET /api/settings answers a non-admin, and the removed admin maps and endpoints stay gone.
 */
#[CoversClass(\OCA\Pipelinq\Controller\SettingsController::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\StandardProtocolPaths::class)]
class SettingsReadContractTest extends TestCase {
	/**
	 * A controller for a user who is or is not an admin, on a server with the given apps.
	 *
	 * @param bool $isAdmin Whether the user is an admin.
	 * @param array<int, string> $installedApps The installed apps.
	 *
	 * @return SettingsController The controller.
	 */
	private function controller(bool $isAdmin, array $installedApps): SettingsController {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($installedApps);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(
			static fn (string $uid): bool => $uid === 'anna' && $isAdmin === true
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getSettings')->willReturn(['register' => '18', 'lead_schema' => '47']);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException(message: 'not registered'));

		return new SettingsController(
			request: $this->createMock(originalClassName: IRequest::class),
			container: $container,
			appManager: $appManager,
			groupManager: $groupManager,
			settingsService: $settings,
			userSession: $userSession,
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()

	/**
	 * A non-admin reads the config, told isAdmin false and whether OpenRegister is installed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-nextcloud-admin-panel-registration-mvp
	 */
	public function testANonAdminReadsTheConfigAndIsToldItIsNoAdmin(): void {
		$attributes = array_map(
			static fn ($attribute): string => $attribute->getName(),
			(new ReflectionMethod(objectOrMethod: SettingsController::class, method: 'index'))->getAttributes()
		);
		$this->assertContains(needle: NoAdminRequired::class, haystack: $attributes);

		$data = $this->controller(isAdmin: false, installedApps: ['files', 'openregister'])->index()->getData();

		$this->assertSame(expected: ['register' => '18', 'lead_schema' => '47'], actual: $data['config']);
		$this->assertFalse(condition: $data['isAdmin']);
		$this->assertTrue(condition: $data['openRegisters']);

		$withoutOr = $this->controller(isAdmin: false, installedApps: ['files'])->index()->getData();
		$this->assertFalse(condition: $withoutOr['openRegisters']);
	}//end testANonAdminReadsTheConfigAndIsToldItIsNoAdmin()

	/**
	 * The admin's read carries none of the four removed maps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-120-object-access-control-and-mcp-administration-are-openregister-owned
	 */
	public function testTheReadCarriesNoneOfTheRemovedMaps(): void {
		$data = $this->controller(isAdmin: true, installedApps: ['openregister'])->index()->getData();

		$this->assertTrue(condition: $data['isAdmin']);
		foreach (['objectenAccess', 'mcpConfig', 'apiTokens', 'oauthConfig'] as $key) {
			$this->assertArrayNotHasKey(key: $key, array: $data);
		}
	}//end testTheReadCarriesNoneOfTheRemovedMaps()

	/**
	 * The route names of the routing table.
	 *
	 * @return array<int, string> The names.
	 */
	private function routeNames(): array {
		$table = include __DIR__ . '/../../../appinfo/routes.php';

		return array_map(
			static fn (array $route): string => (string)($route['name'] ?? ''),
			array_filter(array: $table['routes'], callback: 'is_array')
		);
	}//end routeNames()

	/**
	 * No objecten-access or MCP route is declared, and the controller has no such method.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-120-object-access-control-and-mcp-administration-are-openregister-owned
	 */
	public function testTheObjectenAccessAndMcpEndpointsAreGone(): void {
		$names = $this->routeNames();
		$this->assertContains(needle: 'settings#index', haystack: $names);

		foreach (['getObjectenAccess', 'saveObjectenAccess', 'saveMcp'] as $method) {
			$this->assertNotContains(needle: 'settings#' . $method, haystack: $names);
			$this->assertFalse(condition: method_exists(object_or_class: SettingsController::class, method: $method));
		}
	}//end testTheObjectenAccessAndMcpEndpointsAreGone()

	/**
	 * No token or OAuth route is declared, the controller has no such method and ApiAuthService is gone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-121-rest-api-token-issuance-and-oauth-client-configuration-are-openregister-owned
	 */
	public function testTheTokenAndOauthEndpointsAreGone(): void {
		$names = $this->routeNames();
		$this->assertContains(needle: 'settings#index', haystack: $names);

		foreach (['listTokens', 'generateToken', 'revokeToken', 'saveOAuth'] as $method) {
			$this->assertNotContains(needle: 'settings#' . $method, haystack: $names);
			$this->assertFalse(condition: method_exists(object_or_class: SettingsController::class, method: $method));
		}

		$this->assertFalse(condition: class_exists(class: 'OCA\\Pipelinq\\Service\\ApiAuthService'));
	}//end testTheTokenAndOauthEndpointsAreGone()
}//end class
