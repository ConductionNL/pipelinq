<?php

/**
 * Pipelinq DeceasedContactCheck.
 *
 * Tells whether the BRP reported a contact deceased.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Consent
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Consent;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use Throwable;

/**
 * Whether a contact carries a date of death, which stops every automated send to it.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class DeceasedContactCheck {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig                       $appConfig        App config (contact schema).
	 * @param ObjectServiceInterface           $objectService    OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether the contact has a `deceasedOn` date.
	 *
	 * Fails open: a contact that cannot be read (missing configuration, no such
	 * contact, a failing store) counts as not deceased, so the send goes on to the
	 * consent check rather than being refused for a read error.
	 *
	 * @param string $contactId Contact UUID or slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function isDeceased(string $contactId): bool {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		$register = $this->registerResolver->resolve();
		if ($contactId === '' || $schema === '' || $register === '') {
			return false;
		}

		return trim((string)($this->contactData(contactId: $contactId, target: [$register, $schema])['deceasedOn'] ?? '')) !== '';
	}//end isDeceased()

	/**
	 * The stored contact data, or [] when it cannot be read.
	 *
	 * @param string                    $contactId Contact UUID or slug.
	 * @param array{0:string, 1:string} $target    The register and the contact schema.
	 *
	 * @return array<mixed>
	 */
	private function contactData(string $contactId, array $target): array {
		[$register, $schema] = $target;
		try {
			$data = $this->objectService->find(id: $contactId, options: new ObjectFindOptions(register: $register, schema: $schema))?->jsonSerialize();
		} catch (Throwable $e) {
			return [];
		}

		if (is_array($data) === false) {
			return [];
		}

		return $data;
	}//end contactData()
}//end class
