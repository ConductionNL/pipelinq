<?php

/**
 * Pipelinq BrpDeceasedRecordsEraser.
 *
 * Removes or pseudonymises the records that point at the contact of a deceased person
 * (tickets, leads, consent records and the rest OpenRegister finds for the subject),
 * as the municipality's setting `brp.deceased_related_records` says.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands the erasure of a deceased contact's records to OpenRegister's data subject service.
 *
 * Pseudonymising (the default) keeps each record with the contact's name and identifiers
 * replaced; `delete` removes the whole record. OpenRegister keeps its audit records
 * traceable by actor and time, and withholds a record under a legal hold.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class BrpDeceasedRecordsEraser {
	public const SETTING = 'brp.deceased_related_records';

	public const MODE_PSEUDONYMISE = 'pseudonymise';

	public const MODE_DELETE = 'delete';

	/**
	 * The OpenRegister service that finds and erases what points at a subject.
	 */
	private const REQUEST_SERVICE = 'OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService';

	/**
	 * OpenRegister's erase mode that removes the whole record.
	 */
	private const ERASE_WHOLE_OBJECT = 'whole-object';

	/**
	 * Build the eraser.
	 *
	 * @param ContainerInterface $container The service container.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Erase the records that point at a contact.
	 *
	 * @param string     $contactId The contact's UUID.
	 * @param IAppConfig $appConfig The app configuration holding the municipality's erase setting.
	 *
	 * @return array{erased: int, kept: int} How many records were erased and how many were kept back or failed.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function erase(string $contactId, IAppConfig $appConfig): array {
		if ($contactId === '') {
			return ['erased' => 0, 'kept' => 0];
		}

		try {
			$request = new ErasureRequest(subjectId: $contactId, type: null, eraseMode: $this->eraseMode(appConfig: $appConfig), dryRun: false);
			$result  = $this->container->get(self::REQUEST_SERVICE)->erase(request: $request);
		} catch (Throwable $e) {
			return $this->failed(contactId: $contactId, error: $e);
		}

		return $this->summary(contactId: $contactId, result: (array)$result);
	}//end erase()

	/**
	 * The summary of an erasure OpenRegister could not carry out, with a warning.
	 *
	 * @param string    $contactId The contact's UUID.
	 * @param Throwable $error     What went wrong.
	 *
	 * @return array{erased: int, kept: int} Nothing erased, one failure kept.
	 */
	private function failed(string $contactId, Throwable $error): array {
		$this->logger->warning(
			'BRP retention: the records of a deceased contact could not be erased',
			['contactId' => $contactId, 'error' => $error->getMessage()]
		);

		return ['erased' => 0, 'kept' => 1];
	}//end failed()

	/**
	 * The erase mode the municipality chose; anything but `delete` pseudonymises.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 *
	 * @return string OpenRegister's erase mode.
	 */
	private function eraseMode(IAppConfig $appConfig): string {
		$setting = $appConfig->getValueString(AppIdentity::APP_ID, self::SETTING, self::MODE_PSEUDONYMISE);

		if ($setting === self::MODE_DELETE) {
			return self::ERASE_WHOLE_OBJECT;
		}

		return DataDeletionService::ERASE_MODE_PSEUDONYMISE;
	}//end eraseMode()

	/**
	 * Count what OpenRegister erased and what it kept back, and warn about the latter.
	 *
	 * @param string               $contactId The contact's UUID.
	 * @param array<string, mixed> $result    OpenRegister's erasure report.
	 *
	 * @return array{erased: int, kept: int} The counts.
	 */
	private function summary(string $contactId, array $result): array {
		$kept = 0;
		foreach (['held', 'withheld', 'failed'] as $bucket) {
			$kept += count((array)($result[$bucket] ?? []));
		}

		$summary = ['erased' => count((array)($result['erased'] ?? [])), 'kept' => $kept];
		if ($summary['kept'] > 0) {
			$this->logger->warning(
				'BRP retention: some records of a deceased contact were kept back',
				['contactId' => $contactId, 'kept' => $summary['kept']]
			);
		}

		return $summary;
	}//end summary()
}//end class
