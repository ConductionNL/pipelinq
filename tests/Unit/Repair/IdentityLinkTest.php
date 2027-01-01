<?php

/**
 * Unit tests for IdentityLink.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\IdentityLink;
use PHPUnit\Framework\TestCase;

/**
 * An identity link keeps the raw object and the contactsUid it resolved to.
 */
class IdentityLinkTest extends TestCase {
	/**
	 * Both values are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsTheObjectAndTheContactsUid(): void {
		$link = new IdentityLink(object: ['id' => 'c1', '@self' => ['id' => 'c1']], contactsUid: 'u-1');

		$this->assertSame(['id' => 'c1', '@self' => ['id' => 'c1']], $link->object);
		$this->assertSame('u-1', $link->contactsUid);
	}//end testKeepsTheObjectAndTheContactsUid()
}//end class
