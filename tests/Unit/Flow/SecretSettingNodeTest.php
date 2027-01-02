<?php

/**
 * Tests for the pipelinq.secret-setting flow node.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Flow
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\Pipelinq\Flow\SecretSettingNode;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

#[CoversClass(SecretSettingNode::class)]
class SecretSettingNodeTest extends TestCase {

	/**
	 * The node under test, over an app config that answers nothing.
	 *
	 * @var SecretSettingNode
	 */
	private SecretSettingNode $node;

	/**
	 * Build the node over a stub app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->node = $this->nodeWith(appConfig: $this->createStub(IAppConfig::class));
	}//end setUp()

	/**
	 * The node over the given app config.
	 *
	 * @param IAppConfig $appConfig The app config the node reads.
	 *
	 * @return SecretSettingNode The node.
	 */
	private function nodeWith(IAppConfig $appConfig): SecretSettingNode {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new SecretSettingNode(l10n: $l10n, urls: $this->createStub(IURLGenerator::class), appConfig: $appConfig);
	}//end nodeWith()

	/**
	 * The node over an app config whose every read answers the given value.
	 *
	 * @param string $value The value every read answers.
	 *
	 * @return SecretSettingNode The node.
	 */
	private function nodeAnswering(string $value): SecretSettingNode {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($value);

		return $this->nodeWith(appConfig: $appConfig);
	}//end nodeAnswering()

	/**
	 * The step a shipped flow names, with only the two keys it reads.
	 *
	 * @return void
	 */
	public function testTheNodeIdAndItsKeys(): void {
		$this->assertSame('pipelinq.secret-setting', $this->node->getId());
		$this->assertSame(['setting', 'field'], $this->node->configKeys());
	}//end testTheNodeIdAndItsKeys()

	/**
	 * Only an administrator's flow may put a secret in a message.
	 *
	 * @return void
	 */
	public function testOnlyTheAdminScopeOffersTheNode(): void {
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertFalse($this->node->isAvailableForScope(IManager::SCOPE_USER));
	}//end testOnlyTheAdminScopeOffersTheNode()

	/**
	 * A setting name that could reach past the prefix is refused.
	 *
	 * @return void
	 */
	public function testASettingNameThatIsNotAPlainNameIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig(['setting' => '../mail_password', 'field' => 'secret']);
	}//end testASettingNameThatIsNotAPlainNameIsRefused()

	/**
	 * Both keys are required.
	 *
	 * @return void
	 */
	public function testAMissingFieldIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig(['setting' => 'demo_access_password']);
	}//end testAMissingFieldIsRefused()

	/**
	 * The node reads flow_secret_<setting> and puts it on every item under the field.
	 *
	 * @return void
	 */
	public function testTheSettingLandsOnEveryItem(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('getValueString')
			->with('pipelinq', 'flow_secret_demo_access_password', '')
			->willReturn('Test-Value-42');

		$out = $this->nodeWith(appConfig: $appConfig)->execute(
			new FlowNodeCall(
				items: [['json' => ['uuid' => 'a']], ['json' => ['uuid' => 'b']]],
				config: ['setting' => 'demo_access_password', 'field' => 'demoPassword'],
				context: []
			)
		);

		$this->assertCount(2, $out);
		$this->assertSame(['uuid' => 'a', 'demoPassword' => 'Test-Value-42'], $out[0]['json']);
		$this->assertSame(['uuid' => 'b', 'demoPassword' => 'Test-Value-42'], $out[1]['json']);
	}//end testTheSettingLandsOnEveryItem()

	/**
	 * No items, no read: a firing with nothing to answer does not need the secret.
	 *
	 * @return void
	 */
	public function testNoItemsReadsNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');

		$out = $this->nodeWith(appConfig: $appConfig)->execute(
			new FlowNodeCall(items: [], config: ['setting' => 'demo_access_password', 'field' => 'demoPassword'], context: [])
		);

		$this->assertSame([], $out);
	}//end testNoItemsReadsNothing()

	/**
	 * An unset setting stops the run, and the message names the occ step.
	 *
	 * @return void
	 */
	public function testAnUnsetSettingStopsTheRun(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('occ config:app:set pipelinq flow_secret_demo_access_password --sensitive');
		$this->nodeAnswering(value: '')->execute(
			new FlowNodeCall(
				items: [['json' => ['uuid' => 'a']]],
				config: ['setting' => 'demo_access_password', 'field' => 'demoPassword'],
				context: []
			)
		);
	}//end testAnUnsetSettingStopsTheRun()

	/**
	 * A value a message template would escape is refused rather than mailed changed.
	 *
	 * @return void
	 */
	public function testAValueWithAnEscapedCharacterStopsTheRun(): void {
		$this->expectException(RuntimeException::class);
		$this->nodeAnswering(value: 'Fish&Chips')->execute(
			new FlowNodeCall(
				items: [['json' => ['uuid' => 'a']]],
				config: ['setting' => 'demo_access_password', 'field' => 'demoPassword'],
				context: []
			)
		);
	}//end testAValueWithAnEscapedCharacterStopsTheRun()
}//end class
