<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beta-alignment/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * What the installation docs say about Nextcloud and OpenRegister agrees with appinfo/info.xml.
 */
class BetaAlignmentTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private string $root;

	protected function setUp(): void {
		$this->root = dirname(__DIR__, 3);
	}

	/**
	 * The Nextcloud range info.xml declares.
	 *
	 * @return array{min: string, max: string}
	 */
	private function declaredRange(): array {
		$info = simplexml_load_string((string)file_get_contents($this->root . '/appinfo/info.xml'));
		$this->assertNotFalse($info);
		$nextcloud = $info->dependencies->nextcloud;

		return ['min' => (string)$nextcloud['min-version'], 'max' => (string)$nextcloud['max-version']];
	}

	/**
	 * Scenario: Docs Nextcloud version matches info.xml.
	 *
	 * @return void
	 */
	public function testInstallationDocsStateTheDeclaredNextcloudRange(): void {
		$range = $this->declaredRange();
		$docs = (string)file_get_contents($this->root . '/docs/installation.md');

		$this->assertNotSame('', $range['min']);
		$span = $range['min'] . ' to ' . $range['max'];
		$this->assertStringContainsString('- **Nextcloud ' . $span . '**', $docs);
		$this->assertStringContainsString('Nextcloud ' . $range['min'] . ' or later and is supported through ' . $range['max'], $docs);
		$this->assertStringContainsString('Install Pipelinq on Nextcloud ' . $span, $docs);
	}

	/**
	 * Scenario: Claimed app dependency is documented in info.xml.
	 *
	 * @return void
	 */
	public function testClaimedOpenRegisterDependencyIsDocumentedInInfoXml(): void {
		$xml = (string)file_get_contents($this->root . '/appinfo/info.xml');

		$this->assertStringContainsString('**Requires:** [OpenRegister]', $xml);
		$this->assertMatchesRegularExpression(
			'/<dependencies>.*App dependency.*OpenRegister.*lib\/Settings\/pipelinq_register\.json.*<\/dependencies>/s',
			$xml
		);
		$this->assertFileExists($this->root . '/lib/Settings/pipelinq_register.json');
	}

}//end class
