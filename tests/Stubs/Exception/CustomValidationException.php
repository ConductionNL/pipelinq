<?php

/**
 * Test stub of OpenRegister's CustomValidationException.
 *
 * OpenRegister raises it when an object does not pass its schema on a save;
 * its message names the field. Same name and parent as the real class, so a
 * `catch` or `instanceof` in app code is exercised as it runs live.
 *
 * @category Test
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;

/**
 * Stub: an object failed validation on a save.
 */
class CustomValidationException extends Exception {
	/**
	 * Constructor, in OpenRegister main's shape.
	 *
	 * @param string               $message The validation message.
	 * @param array<string, mixed> $errors  The validation errors.
	 */
	public function __construct(
		string $message,
		private array $errors = [],
	) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * The validation errors.
	 *
	 * @return array<string, mixed> The errors.
	 */
	public function getErrors(): array {
		return $this->errors;
	}//end getErrors()
}//end class
