<?php

/**
 * Tests for SystemTagController: the tag actions the lead source and request channel controllers share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\LeadSourceController;
use OCA\Pipelinq\Controller\RequestChannelController;
use OCA\Pipelinq\Controller\SystemTagController;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The shared actions keep their access rules on both controllers that inherit them.
 */
#[CoversClass(SystemTagController::class)]
class SystemTagControllerTest extends TestCase {

	/**
	 * The controllers that inherit the tag actions.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function controllers(): array {
		return [
			'lead source' => [LeadSourceController::class],
			'request channel' => [RequestChannelController::class],
		];
	}//end controllers()

	/**
	 * Listing is open to every user; changing tags needs the admin setting.
	 *
	 * @param class-string $controller The controller class.
	 *
	 * @return void
	 */
	#[DataProvider('controllers')]
	public function testTheInheritedActionsKeepTheirAccessRules(string $controller): void {
		$open = (new ReflectionMethod($controller, 'index'))->getAttributes(NoAdminRequired::class);
		self::assertCount(expectedCount: 1, haystack: $open);

		foreach (['create', 'update', 'destroy'] as $action) {
			$guarded = (new ReflectionMethod($controller, $action))->getAttributes(AuthorizedAdminSetting::class);
			self::assertCount(expectedCount: 1, haystack: $guarded, message: $action);
		}
	}//end testTheInheritedActionsKeepTheirAccessRules()
}//end class
