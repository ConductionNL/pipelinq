<?php

/**
 * Admin endpoints of the settings controller name the delegated settings class.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\SettingsController;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each admin endpoint is delegable like the app's other admin endpoints.
 */
class SettingsControllerDelegatedSettingsTest extends TestCase
{
	/**
	 * Endpoints whose authorization attribute must name AdminSettings.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function endpoints(): array
	{
		return [
			'update'   => [SettingsController::class, 'update'],
			'create'   => [SettingsController::class, 'create'],
			'reimport' => [SettingsController::class, 'reimport'],
		];
	}//end endpoints()

	/**
	 * The attribute names the delegated settings class.
	 *
	 * @param class-string $class  The controller class.
	 * @param string       $method The endpoint method.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testEndpointNamesTheDelegatedSettingsClass(string $class, string $method): void
	{
		$attributes = (new \ReflectionMethod($class, $method))->getAttributes(AuthorizedAdminSetting::class);
		$this->assertCount(expectedCount: 1, haystack: $attributes);
		$this->assertSame(expected: ['settings' => AdminSettings::class], actual: $attributes[0]->getArguments());
	}//end testEndpointNamesTheDelegatedSettingsClass()
}//end class
