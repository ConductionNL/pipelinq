<?php

/**
 * A closed setup wizard stays closed in every browser.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/setup-wizard-close-on-server/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\SetupController;
use OCA\Pipelinq\Service\Demo\DemoRegisterImporter;
use OCA\Pipelinq\Service\DemoSeedService;
use OCA\Pipelinq\Service\SettingsService;
use OCA\Pipelinq\Service\Setup\DemoDataSetup;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Closing the wizard used to live in one browser's localStorage, so every
 * fresh browser opened it again. nextcloud-vue 2.71 posts the manifest's
 * `setup.dismissAction` and reads `dismissed` back from the status.
 */
#[CoversClass(\OCA\Pipelinq\Controller\SetupController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Iban::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsValueGuard::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Service\Setup\DemoDataSetup::class)]
class SetupControllerDismissTest extends TestCase {

	/**
	 * The in-memory app config the controller reads and writes.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Every key the controller wrote, in order.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Reset the in-memory config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config  = [];
		$this->written = [];
	}//end setUp()

	/**
	 * Build the controller on an app config that keeps what it is given.
	 *
	 * @param array<string, mixed> $params The request body.
	 *
	 * @return SetupController
	 */
	private function controller(array $params = []): SetupController {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')
			->willReturnCallback(function (string $app, string $key, string $default = ''): string {
				return ($this->config[$key] ?? $default);
			});
		$appConfig->method('setValueString')
			->willReturnCallback(function (string $app, string $key, string $value): bool {
				$this->config[$key]  = $value;
				$this->written[$key] = $value;

				return true;
			});

		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')
			->willReturnCallback(static function (string $key, $default = null) use ($params) {
				return ($params[$key] ?? $default);
			});

		$demoSeed = $this->createStub(DemoSeedService::class);
		$demoSeed->method('listChoices')->willReturn([]);

		return new SetupController(
			'pipelinq',
			$request,
			$appConfig,
			$this->createStub(SettingsService::class),
			new DemoDataSetup($appConfig, $demoSeed, $this->createStub(DemoRegisterImporter::class), new NullLogger()),
			$this->createStub(IAppManager::class),
			new NullLogger()
		);
	}//end controller()

	/**
	 * A wizard nobody closed reports `dismissed: false`.
	 *
	 * @return void
	 */
	public function testStatusSaysNotDismissedUntilSomeoneClosesTheWizard(): void {
		$status = $this->controller()->status()->getData();

		$this->assertArrayHasKey('dismissed', $status);
		$this->assertFalse($status['dismissed']);
	}//end testStatusSaysNotDismissedUntilSomeoneClosesTheWizard()

	/**
	 * The manifest's dismiss action records the setup version, and the status reports it.
	 *
	 * @return void
	 */
	public function testClosingTheWizardIsRecordedAndReportedAtTheSetupVersion(): void {
		$response = $this->controller(['finished' => false])->runAction('dismiss-setup');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['success']);

		$status = $this->controller()->status()->getData();
		$this->assertSame($status['version'], $status['dismissed']);
	}//end testClosingTheWizardIsRecordedAndReportedAtTheSetupVersion()

	/**
	 * Closing the wizard answers no step: it only stores the version.
	 *
	 * @return void
	 */
	public function testClosingTheWizardOverwritesNoChoice(): void {
		$this->config['demo_dataset'] = 'demo';
		$this->config['currency']     = 'EUR';

		$this->controller(['finished' => true])->runAction('dismiss-setup');

		$this->assertSame(['setup_dismissed_version'], array_keys($this->written));
		$this->assertSame('demo', $this->config['demo_dataset']);
		$this->assertSame('EUR', $this->config['currency']);

		// The organisation step was never answered and stays open.
		$status = $this->controller()->status()->getData();
		$this->assertFalse($status['steps']['organisation']['done']);
	}//end testClosingTheWizardOverwritesNoChoice()

	/**
	 * A stored value that is not a version reads as not dismissed.
	 *
	 * @return void
	 */
	public function testAGarbledRecordDoesNotKeepTheWizardClosed(): void {
		$this->config['setup_dismissed_version'] = 'yes';

		$this->assertFalse($this->controller()->status()->getData()['dismissed']);
	}//end testAGarbledRecordDoesNotKeepTheWizardClosed()

	/**
	 * The action the manifest names is one this controller answers.
	 *
	 * @return void
	 */
	public function testTheManifestDismissActionIsAnActionTheControllerAnswers(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$action   = ($manifest['setup']['dismissAction'] ?? '');

		$this->assertNotSame('', $action, 'manifest.setup.dismissAction is not declared');
		$this->assertSame(Http::STATUS_OK, $this->controller()->runAction($action)->getStatus());
	}//end testTheManifestDismissActionIsAnActionTheControllerAnswers()

	/**
	 * An action id the controller does not know is answered 404 and changes nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownActionIsNotFoundAndWritesNothing(): void {
		$response = $this->controller()->runAction('reticulate-splines');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(
			['success' => false, 'message' => 'Unknown setup action: reticulate-splines'],
			$response->getData()
		);
		$this->assertSame([], $this->written);
	}//end testAnUnknownActionIsNotFoundAndWritesNothing()

	/**
	 * The organisation step's IBAN is refused when its check digits do not add
	 * up, and nothing of that post is stored.
	 *
	 * @return void
	 */
	public function testAnInvalidIbanFromTheOrganisationStepIsRefusedAndNothingIsStored(): void {
		$response = $this->controller(
			params: ['receipt_company_name' => 'Zonnewerk Zuidwaard', 'receipt_company_iban' => 'NL92ABNA0417164300']
		)->saveConfig();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertFalse(condition: $response->getData()['success']);
		$this->assertStringContainsString(needle: 'This IBAN is not valid', haystack: $response->getData()['message']);
		$this->assertSame(expected: [], actual: $this->written);
	}//end testAnInvalidIbanFromTheOrganisationStepIsRefusedAndNothingIsStored()

	/**
	 * A valid IBAN is stored as entered.
	 *
	 * @return void
	 */
	public function testAValidIbanFromTheOrganisationStepIsStored(): void {
		$response = $this->controller(params: ['receipt_company_iban' => 'NL91 ABNA 0417 1643 00'])->saveConfig();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'NL91 ABNA 0417 1643 00', actual: $this->written['receipt_company_iban']);
	}//end testAValidIbanFromTheOrganisationStepIsStored()
}//end class
