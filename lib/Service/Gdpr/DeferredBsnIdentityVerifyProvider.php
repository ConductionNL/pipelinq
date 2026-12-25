<?php

/**
 * Pipelinq DeferredBsnIdentityVerifyProvider.
 *
 * What pipelinq adds to OpenRegister's `IdentityVerifyRegistry` at boot. The
 * registry wants an instance, and boot runs on every request of every app, but
 * a DSAR identity check is rare: building {@see PipelinqBsnIdentityVerifyProvider}
 * there builds the Haal Centraal BRP client chain for requests that never ask.
 * This stand-in answers the provider id itself and builds the real provider
 * on the first verification.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Gdpr
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-or-seam-bindings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Gdpr;

use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyProvider;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyResult;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers as pipelinq's BSN/BRP identity provider and builds the real one on first use.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Gdpr
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/avg-or-seam-bindings/spec.md
 */
final class DeferredBsnIdentityVerifyProvider implements IdentityVerifyProvider {

	/**
	 * The real provider, once a verification asked for it.
	 *
	 * @var IdentityVerifyProvider|null
	 */
	private ?IdentityVerifyProvider $provider = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Builds the real provider on first use.
	 * @param LoggerInterface    $logger    Told when the real provider cannot be built.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The real provider's id, so the NL pack selector finds it without building it.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md
	 */
	#[Override]
	public function getProviderId(): string {
		return PipelinqBsnIdentityVerifyProvider::PROVIDER_ID;
	}//end getProviderId()

	/**
	 * Verify through the real provider, building it on first use.
	 *
	 * Fail-closed (ADR-005 / CWE-863): when the real provider cannot be built,
	 * the subject is reported `failed`, never `verified`.
	 *
	 * @param string               $caseUuid The DSAR case object uuid.
	 * @param array<string, mixed> $case     The case's serialised payload.
	 *
	 * @return IdentityVerifyResult The real provider's outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OR's IdentityVerifyResult is a value
	 *  object constructed only through its named static factories.
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md
	 */
	#[Override]
	public function verify(string $caseUuid, array $case): IdentityVerifyResult {
		try {
			$this->provider ??= $this->container->get(PipelinqBsnIdentityVerifyProvider::class);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: the BSN identity provider could not be built',
				['reason' => $e->getMessage()]
			);
			return IdentityVerifyResult::failed(
				providerId: PipelinqBsnIdentityVerifyProvider::PROVIDER_ID,
				message: 'Identity verification is not available.'
			);
		}

		return $this->provider->verify(caseUuid: $caseUuid, case: $case);
	}//end verify()
}//end class
