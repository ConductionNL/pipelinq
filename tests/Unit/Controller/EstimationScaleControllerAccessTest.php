<?php

/**
 * The estimation-scale routes are admin-only.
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
 *
 * @spec openspec/specs/project-portfolio/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\EstimationScaleController;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every route on /api/settings/estimation-scales keeps Nextcloud's admin check.
 */
class EstimationScaleControllerAccessTest extends TestCase {

	/**
	 * The three routed methods carry the admin-setting guard and none of the
	 * attributes that would open them to a non-administrator, so Nextcloud's
	 * security middleware refuses a user who is not an administrator.
	 *
	 * @return void
	 */
	public function testOnlyAdministratorsReachTheRoutes(): void {
		$routes = [];
		foreach (require __DIR__.'/../../../appinfo/routes.php' as $list) {
			foreach ($list as $route) {
				if (str_starts_with((string)($route['url'] ?? ''), '/api/settings/estimation-scales') === true) {
					$routes[] = explode('#', $route['name'])[1];
				}
			}
		}

		$this->assertSame(['index', 'create', 'setActive'], $routes);
		foreach ($routes as $method) {
			$reflection = new ReflectionMethod(EstimationScaleController::class, $method);
			$this->assertSame([], $reflection->getAttributes(NoAdminRequired::class), $method);
			$this->assertSame([], $reflection->getAttributes(PublicPage::class), $method);
			$guard = $reflection->getAttributes(AuthorizedAdminSetting::class);
			$this->assertCount(1, $guard, $method);
			$this->assertSame(['settings' => AdminSettings::class], $guard[0]->getArguments(), $method);
		}
	}//end testOnlyAdministratorsReachTheRoutes()
}//end class
