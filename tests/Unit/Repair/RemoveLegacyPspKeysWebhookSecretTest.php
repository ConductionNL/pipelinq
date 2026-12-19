<?php

/**
 * Unit test: the RemoveLegacyPspKeys repair step leaves the webhook secret in place.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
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
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#requirement-the-webhook-secret-remains-app-held
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\RemoveLegacyPspKeys;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins that only the retired PSP keys are deleted, never `webhookSecret`.
 */
final class RemoveLegacyPspKeysWebhookSecretTest extends TestCase {

	/**
	 * With every provider's apiKey, apiSecret and webhookSecret stored, the
	 * step deletes the apiKey and apiSecret rows and no webhookSecret row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#requirement-the-webhook-secret-remains-app-held
	 */
	public function testTheWebhookSecretIsLeftUntouched(): void {
		$stored = [];
		foreach (['mollie', 'ccv', 'adyen', 'stripe'] as $provider) {
			foreach (['apiKey', 'apiSecret', 'webhookSecret'] as $field) {
				$stored['payment_provider.' . $provider . '.' . $field] = 'ENC:' . $provider . '-' . $field;
			}
		}

		$deleted = [];
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			static function (string $app, string $key) use (&$deleted): void {
				$deleted[] = $key;
			}
		);

		$step = new RemoveLegacyPspKeys(appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$step->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertCount(expectedCount: 8, haystack: $deleted);
		foreach ($deleted as $key) {
			$this->assertMatchesRegularExpression(pattern: '/\.(apiKey|apiSecret)$/', string: $key);
		}

		$this->assertSame(expected: [], actual: preg_grep('/webhookSecret$/', $deleted));
	}//end testTheWebhookSecretIsLeftUntouched()
}//end class
