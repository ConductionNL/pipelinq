<?php

/**
 * Test stub for OpenRegister's FormDestination.
 *
 * Mirrors the constructor and public properties of
 * OCA\OpenRegister\Service\Form\FormDestination. The schema is typed as an
 * object here so the suite's fake schemas can stand in for OpenRegister's
 * Schema entity.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * The schema a form writes into and the audience it is filled in by.
 */
final class FormDestination {

	/**
	 * Constructor.
	 *
	 * @param object      $schema   The destination schema.
	 * @param string|null $audience The audience: public or authenticated.
	 */
	public function __construct(
		public readonly object $schema,
		public readonly ?string $audience = null,
	) {
	}//end __construct()
}//end class
