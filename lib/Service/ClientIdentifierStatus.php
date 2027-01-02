<?php

/**
 * Pipelinq ClientIdentifierStatus.
 *
 * The outcomes a register check of a client's number can have. The lookups
 * that ask a register answer with these, so they need not know the class that
 * combines their answers.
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
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/specs/client-registry-numbers/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The outcome of a register check of a client's number.
 *
 * @spec openspec/changes/clients-registry-numbers-and-enrichment/specs/client-registry-numbers/spec.md
 */
final class ClientIdentifierStatus {

	/**
	 * Not checked yet, or not checkable here.
	 *
	 * @var string
	 */
	public const UNCHECKED = 'unchecked';

	/**
	 * The register knows the number.
	 *
	 * @var string
	 */
	public const VALID = 'valid';

	/**
	 * The register does not know the number.
	 *
	 * @var string
	 */
	public const INVALID = 'invalid';

	/**
	 * The register could not be reached.
	 *
	 * @var string
	 */
	public const UNAVAILABLE = 'unavailable';
}//end class
