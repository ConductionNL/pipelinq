<?php

/**
 * Pipelinq Portal Session Opens No Nextcloud Login Test
 *
 * A portal session is a record of the portal's own, never a Nextcloud login:
 * the services that sign a client in and keep the session cannot reach the
 * Nextcloud user session, so a portal session opens nothing outside the
 * portal API.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/customer-portal/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalAuthService;
use OCA\Pipelinq\Service\Portal\PortalSessionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The portal's sign-in and session services stay apart from Nextcloud's login.
 */
final class PortalSessionOpensNoNextcloudLoginTest extends TestCase {
	/**
	 * Nextcloud types that open or read a Nextcloud login.
	 */
	private const LOGIN_TYPES = ['OCP\\IUserSession', 'OCP\\ISession', 'OCP\\IUserManager', 'OC\\User\\Session'];

	/**
	 * The services that sign a client in and keep the portal session.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function portalSessionServices(): array {
		return [
			'sign-in' => [PortalAuthService::class],
			'session' => [PortalSessionManager::class],
		];
	}//end portalSessionServices()

	/**
	 * Neither service takes, imports or names a Nextcloud login type.
	 *
	 * @param class-string $class The service.
	 *
	 * @return void
	 */
	#[DataProvider('portalSessionServices')]
	public function testTheServiceCannotOpenANextcloudLogin(string $class): void {
		$reflection = new ReflectionClass($class);
		$constructor = $reflection->getConstructor();
		$types = [];
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			$types[] = (string) $parameter->getType();
		}

		$source = (string) file_get_contents((string) $reflection->getFileName());
		foreach (self::LOGIN_TYPES as $loginType) {
			foreach ($types as $type) {
				$this->assertStringNotContainsString(ltrim($loginType, '\\'), ltrim($type, '?\\'), $class.' takes '.$loginType);
			}

			$this->assertStringNotContainsString('use '.$loginType.';', $source, $class.' imports '.$loginType);
		}

		$this->assertDoesNotMatchRegularExpression('/->(setUser|login|completeLogin|createSessionToken)\(/', $source);
	}//end testTheServiceCannotOpenANextcloudLogin()
}//end class
