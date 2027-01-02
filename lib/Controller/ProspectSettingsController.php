<?php

/**
 * Pipelinq ProspectSettingsController.
 *
 * Controller for managing prospect ICP settings (admin only).
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-ideal-customer-profile-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\IcpConfigServiceInterface;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Container\ContainerInterface;

/**
 * Controller for prospect ICP settings (admin only).
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-ideal-customer-profile-configuration
 */
class ProspectSettingsController extends Controller {
	use OpenRegisterServiceLookup;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ContainerInterface $container The container.
	 * @param IAppManager $appManager The app manager.
	 * @param IcpConfigServiceInterface $icpConfig The ICP config service.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private IcpConfigServiceInterface $icpConfig,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Get current ICP configuration.
	 *
	 * Admin-only endpoint (requires admin settings permission).
	 *
	 * @return JSONResponse The ICP settings.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-ideal-customer-profile-configuration
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(data: $this->icpConfig->getSettings());
	}//end index()

	/**
	 * Save ICP configuration.
	 *
	 * Admin-only endpoint (requires admin settings permission).
	 *
	 * @return JSONResponse The save result.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-ideal-customer-profile-configuration
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(): JSONResponse {
		$data = $this->request->getParams();

		$invalid = $this->invalidCountField(data: $data);
		if ($invalid !== null) {
			return new JSONResponse(data: ['error' => $invalid.' must be a whole number of 0 or more'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse(data: ['status' => 'saved', 'icpHash' => $this->icpConfig->saveSettings(data: $data)]);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}//end try
	}//end update()

	/**
	 * The first employee-count field that is not a whole number of 0 or more.
	 *
	 * A count that is not a whole number would silently be stored as 0.
	 *
	 * @param array<string, mixed> $data The submitted settings.
	 *
	 * @return string|null The field name, or null when every count is valid.
	 */
	private function invalidCountField(array $data): ?string {
		foreach (['employeeCountMin', 'employeeCountMax'] as $field) {
			if (isset($data[$field]) === true && $this->isCount(value: $data[$field]) === false) {
				return $field;
			}
		}

		return null;
	}//end invalidCountField()

	/**
	 * Whether a value is a whole number of zero or more.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return bool True for 0, 1, 2, ... (as a number or as text).
	 */
	private function isCount(mixed $value): bool {
		if (is_int($value) === true) {
			return $value >= 0;
		}

		if (is_string($value) === false) {
			return false;
		}

		return filter_var(trim($value), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false;
	}//end isCount()
}//end class
