<?php

/**
 * A contract's named signer can carry the portal subject it is bound to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.app
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

class ContractSignerSubjectDeclarationTest extends TestCase {

	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * The merged `signers` property of the sales contract schema.
	 *
	 * @return array<string, mixed> The signers property.
	 */
	private function signers(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(realpath(self::APP_ROOT));

		$schemas = ((new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'] ?? []);

		return (array)($schemas['salesContract']['properties']['signers'] ?? []);
	}//end signers()

	/**
	 * The signer item declares the optional portal subject.
	 *
	 * @return void
	 */
	public function testASignerCarriesThePortalSubjectItIsBoundTo(): void {
		$items = (array)($this->signers()['items']['properties'] ?? []);

		$this->assertArrayHasKey(key: 'subjectRef', array: $items);
		$this->assertSame(expected: 'string', actual: $items['subjectRef']['type']);
	}//end testASignerCarriesThePortalSubjectItIsBoundTo()

	/**
	 * The subject stays optional, so a signer without an account is matched by name.
	 *
	 * @return void
	 */
	public function testASignerWithoutAnAccountIsStillMatchedByName(): void {
		$items = (array)($this->signers()['items'] ?? []);

		$this->assertArrayNotHasKey(key: 'required', array: $items, message: 'subjectRef must stay optional');
		$this->assertArrayHasKey(key: 'name', array: (array)$items['properties']);
		$this->assertArrayHasKey(key: 'state', array: (array)$items['properties']);
	}//end testASignerWithoutAnAccountIsStillMatchedByName()
}//end class
