<?php

/**
 * Test-only mirror of OpenRegister's FileUpload, loaded when OpenRegister itself is absent.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Test stub of an OpenRegister value object; behaviour owned by OpenRegister.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * A file's name, content, share toggle and tags.
 */
final class FileUpload {

	/**
	 * @param string            $fileName The file name.
	 * @param mixed             $content  The file content.
	 * @param bool              $share    Whether to share the file.
	 * @param array<int,string> $tags     Tags for the file.
	 */
	public function __construct(
		public string $fileName,
		public mixed $content,
		public bool $share,
		public array $tags=[],
	) {
	}//end __construct()
}//end class
