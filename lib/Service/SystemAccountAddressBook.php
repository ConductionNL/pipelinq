<?php

/**
 * Gives the system account the address book a contact made from a form is written to.
 *
 * A website form submit runs as the disabled `pipelinq-system` account. The
 * contact a lead brings (SubmittedLeadIntake) is provisioned as a Nextcloud
 * contact card first, in the first writable address book of the account that
 * is active, and a disabled account that never signed in has none, so the
 * lead stayed without its contact. Creating the default book once fixes that.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Makes sure the system account has a contacts address book.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */
class SystemAccountAddressBook {

	/**
	 * Nextcloud's CardDAV backend, resolved by name: the DAV app may be off.
	 *
	 * @var string
	 */
	private const BACKEND = 'OCA\DAV\CardDAV\CardDavBackend';

	/**
	 * The URI of the default address book.
	 *
	 * @var string
	 */
	private const BOOK_URI = 'contacts';

	/**
	 * Constructor.
	 *
	 * @param SystemAccountRunnerInterface $account   The account that needs the book.
	 * @param ContainerInterface   $container Reaches the CardDAV backend.
	 * @param LoggerInterface      $logger    PSR logger.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly SystemAccountRunnerInterface $account,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Create the account's default address book unless it has one.
	 *
	 * @return string `created`, `present` or `unavailable` (no DAV app, or the write failed).
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function ensure(): string {
		try {
			$backend   = $this->container->get(self::BACKEND);
			$principal = ('principals/users/' . $this->account->account()->getUID());
			if ($backend->getAddressBooksForUser($principal) !== []) {
				return 'present';
			}

			$backend->createAddressBook($principal, self::BOOK_URI, ['{DAV:}displayname' => 'Contacts']);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: the system account has no address book for form contacts', ['exception' => $e->getMessage()]);
			return 'unavailable';
		}

		return 'created';

	}//end ensure()
}//end class
