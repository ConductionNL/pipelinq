<?php

/**
 * Pipelinq AccountAddressBook.
 *
 * Whether an account owns a CardDAV addressbook. Nextcloud makes an account's
 * first addressbook when that account signs in for the first time, so an
 * account made only to act as pipelinq's background service account has none.
 * A public form's contact is written to that account's addressbook, so without
 * one the lead is saved without its contact, client and touchpoint.
 *
 * The contacts manager cannot answer this for another account: it lists the
 * addressbooks of whoever acted first in the request, once. So this reads the
 * owner column of the addressbooks table, one row at most.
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
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers whether an account owns an addressbook.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class AccountAddressBook {
	/**
	 * The CardDAV principal prefix of a Nextcloud account.
	 *
	 * @var string
	 */
	public const PRINCIPAL_PREFIX = 'principals/users/';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Reads the addressbooks table.
	 * @param LoggerInterface $logger Logs a failed read.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the account owns at least one addressbook.
	 *
	 * An empty uid owns none. A failed read answers null: unknown, so nobody
	 * is told the account lacks one when it may not.
	 *
	 * @param string $userId The account.
	 *
	 * @return bool|null True when it owns one, false when it owns none, null when unknown.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function owns(string $userId): ?bool {
		if ($userId === '') {
			return false;
		}

		try {
			return $this->firstAddressBook(userId: $userId) !== false;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: could not read whether an account has an addressbook',
				['userId' => $userId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end owns()

	/**
	 * The first addressbook row of the account; false when it has none.
	 *
	 * @param string $userId The account.
	 *
	 * @return mixed The row, or false.
	 *
	 * @throws \OCP\DB\Exception When the database cannot be read.
	 */
	private function firstAddressBook(string $userId): mixed {
		$query = $this->db->getQueryBuilder();
		$query->select('id')
			->from('addressbooks')
			->where($query->expr()->eq('principaluri', $query->createNamedParameter(self::PRINCIPAL_PREFIX.$userId)))
			->setMaxResults(1);
		$result = $query->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		return $row;
	}//end firstAddressBook()
}//end class
