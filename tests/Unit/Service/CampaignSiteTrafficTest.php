<?php

/**
 * Unit tests for CampaignSiteTraffic.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CampaignLinkDecorator;
use OCA\Pipelinq\Service\CampaignSiteTraffic;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Whether portaliq is installed is read from its application class.
 */
#[CoversClass(\OCA\Pipelinq\Service\CampaignSiteTraffic::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
class CampaignSiteTrafficTest extends TestCase {

	/**
	 * Without portaliq's application class, portaliq is not installed.
	 *
	 * @return void
	 */
	public function testPortaliqIsNotInstalledWithoutItsApplicationClass(): void {
		$this->assertFalse(class_exists(CampaignSiteTraffic::PORTALIQ_PROBE_CLASS));

		$appConfig = $this->createMock(IAppConfig::class);
		$traffic   = new CampaignSiteTraffic(
			container: $this->createMock(ContainerInterface::class),
			appConfig: $appConfig,
			decorator: $this->createMock(CampaignLinkDecorator::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertFalse($traffic->isPortaliqInstalled());
	}//end testPortaliqIsNotInstalledWithoutItsApplicationClass()
}//end class
