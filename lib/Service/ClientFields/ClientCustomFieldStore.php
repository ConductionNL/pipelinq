<?php

/**
 * Pipelinq ClientCustomFieldStore.
 *
 * Where the custom client fields and the client schema id are kept in the app
 * config. The rules about the fields live in {@see ClientCustomFields}.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ClientFields;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * The app-config side of the custom client fields.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
class ClientCustomFieldStore {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The stored fields as the app config holds them: a JSON string, empty when none.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function read(): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, ClientCustomFields::KEY, '');
	}//end read()

	/**
	 * Store the list.
	 *
	 * @param array<int, array<string, mixed>> $fields The fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function write(array $fields): void {
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			ClientCustomFields::KEY,
			(string) json_encode(array_values($fields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end write()

	/**
	 * The configured client schema id, or an empty string when Pipelinq is not configured yet.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function clientSchemaId(): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
	}//end clientSchemaId()
}//end class
