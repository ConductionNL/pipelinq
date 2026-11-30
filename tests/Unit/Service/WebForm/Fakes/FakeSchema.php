<?php

/**
 * Test fake for the website form suite: an OpenRegister Schema that carries only its slug.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm\Fakes;

use OCA\OpenRegister\Db\Schema;

/**
 * A Schema with a readable slug: OpenRegister main's FormDestination takes a Schema, not any object.
 */
class FakeSchema extends Schema {
	/**
	 * The schema slug, public so the fake validator can read it.
	 *
	 * @var string|null
	 */
	public ?string $slug = null;

	/**
	 * Constructor.
	 *
	 * @param string $slug The schema slug.
	 */
	public function __construct(string $slug) {
		$this->slug = $slug;
	}//end __construct()
}//end class
