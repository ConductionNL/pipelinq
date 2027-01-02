<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PreferencesController;
use ReflectionMethod;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A preference is stored as the Nextcloud user value 'pref_' + key, and Nextcloud throws
 * (a 500 page) on a key over 64 characters: a long key must be cut so the stored key fits.
 */
#[CoversClass(\OCA\Pipelinq\Controller\PreferencesController::class)]
class PreferenceKeyLengthTest extends TestCase {
	public function testALongKeyIsCutSoTheStoredKeyFitsNextcloudsLimit(): void {
		$method = new ReflectionMethod(PreferencesController::class, 'sanitizeKey');
		$controller = (new \ReflectionClass(PreferencesController::class))->newInstanceWithoutConstructor();
		$safe = $method->invoke($controller, str_repeat('a', 100));

		$this->assertSame(str_repeat('a', 59), $safe);
		$this->assertLessThanOrEqual(64, strlen('pref_'.$safe));
	}
}
