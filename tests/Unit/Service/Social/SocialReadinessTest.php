<?php

/**
 * Unit tests for SocialReadiness.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialReadiness;
use PHPUnit\Framework\TestCase;

/**
 * The readiness states are stored and reported by name, so the names must not change.
 */
class SocialReadinessTest extends TestCase {

	/**
	 * The three states carry their stored names.
	 *
	 * @return void
	 */
	public function testTheStatesCarryTheirStoredNames(): void {
		$this->assertSame(expected: 'ready', actual: SocialReadiness::READY);
		$this->assertSame(expected: 'preview', actual: SocialReadiness::PREVIEW);
		$this->assertSame(expected: 'not_configured', actual: SocialReadiness::NOT_CONFIGURED);
	}//end testTheStatesCarryTheirStoredNames()

	/**
	 * The gateway keeps the old constants, with the same names.
	 *
	 * @return void
	 */
	public function testTheGatewayConstantsNameTheSameStates(): void {
		$this->assertSame(expected: SocialReadiness::READY, actual: SocialBrokerGateway::READY);
		$this->assertSame(expected: SocialReadiness::PREVIEW, actual: SocialBrokerGateway::PREVIEW);
		$this->assertSame(expected: SocialReadiness::NOT_CONFIGURED, actual: SocialBrokerGateway::NOT_CONFIGURED);
	}//end testTheGatewayConstantsNameTheSameStates()
}//end class
