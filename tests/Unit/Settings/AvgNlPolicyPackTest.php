<?php

/**
 * Behavioural tests for the NL AVG/DSAR policy pack that pipelinq ships as register data.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/avg-nl-policy-pack/spec.md#requirement-the-nl-pack-defines-retention-windows-intake-channels-roles-template-refs-and-seam-selectors
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pack is plain register data with the Dutch deadlines, windows, channels and safe placeholders.
 */
class AvgNlPolicyPackTest extends TestCase {

	/**
	 * The pack object from the register fragment.
	 *
	 * @return array<string, mixed> The pack object.
	 */
	private function pack(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/41-avg-nl-policy-pack.json';
		$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		$objects = $data['components']['objects'];
		$this->assertCount(1, $objects);
		return $objects[0];
	}//end pack()

	/**
	 * The pack is an object of the policy-pack register and carries no code.
	 *
	 * @return void
	 */
	public function testThePackIsRegisterData(): void {
		$pack = $this->pack();

		$this->assertSame('dsar-policy-packs', $pack['@self']['register']);
		$this->assertSame('dsarPolicyPack', $pack['@self']['schema']);
		$this->assertSame('pack-nl-pipelinq', $pack['@self']['slug']);
		$this->assertSame('nl', $pack['jurisdiction']);
	}//end testThePackIsRegisterData()

	/**
	 * The deadlines and escalation tiers are the art-12 values.
	 *
	 * @return void
	 */
	public function testDeadlinesAndEscalationTiers(): void {
		$pack = $this->pack();

		$this->assertSame(30, $pack['deadlineDurationDays']);
		$this->assertSame(60, $pack['extensionDurationDays']);
		$this->assertSame(
			['reminder' => -7, 'escalation' => -3, 'breach' => 0],
			array_column($pack['escalationTiers'], 'offsetDays', 'tier')
		);
	}//end testDeadlinesAndEscalationTiers()

	/**
	 * Retention windows and intake channels resolve by name from the pack.
	 *
	 * @return void
	 */
	public function testRetentionWindowsAndIntakeChannels(): void {
		$pack = $this->pack();

		$windows = array_column($pack['retentionWindows'], 'durationMonths', 'key');
		$this->assertSame(84, $windows['boekhoudplicht']);
		$this->assertSame(60, $windows['rvig']);
		$this->assertArrayHasKey('standard', $windows);
		$this->assertSame(['handmatig', 'email', 'balie', 'post', 'webformulier'], $pack['intakeChannels']);
	}//end testRetentionWindowsAndIntakeChannels()

	/**
	 * Every denial ground has a Dutch label and a statutory citation.
	 *
	 * @return void
	 */
	public function testDenialGroundsCarryLabelAndCitation(): void {
		$grounds = $this->pack()['denialGrounds'];

		$this->assertNotEmpty($grounds);
		foreach ($grounds as $ground) {
			$this->assertNotSame('', trim((string) ($ground['key'] ?? '')));
			$this->assertNotSame('', trim((string) ($ground['label'] ?? '')), (string) $ground['key']);
			$this->assertStringContainsString('AVG', (string) ($ground['citation'] ?? ''), (string) $ground['key']);
		}
	}//end testDenialGroundsCarryLabelAndCitation()

	/**
	 * The seam selectors name the providers and every id, role and template is a placeholder.
	 *
	 * @return void
	 */
	public function testSeamSelectorsAndPlaceholders(): void {
		$pack = $this->pack();

		$this->assertSame(PipelinqBsnIdentityVerifyProvider::PROVIDER_ID, $pack['identityVerifyProvider']);
		$this->assertSame(PipelinqApRegulatorEscalateProvider::PROVIDER_ID, $pack['regulatorEscalateProvider']);
		foreach ([...array_values($pack['roleMapping']), ...array_values($pack['templates'])] as $reference) {
			$this->assertMatchesRegularExpression('/^<(role|template)-id>$/', (string) $reference);
		}
	}//end testSeamSelectorsAndPlaceholders()
}//end class
