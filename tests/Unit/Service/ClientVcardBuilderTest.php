<?php

/**
 * Unit tests for ClientVcardBuilder.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ClientVcardBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A client written as a vCard.
 */
#[CoversClass(ClientVcardBuilder::class)]
class ClientVcardBuilderTest extends TestCase {

	/**
	 * A filled client carries FN, EMAIL, TEL, ADR and URL.
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-export-client-as-vcard
	 *
	 * @return void
	 */
	public function testAFilledClientCarriesTheSpecifiedProperties(): void {
		$card = (new ClientVcardBuilder())->build(client: [
			'name' => 'Gemeente Utrecht',
			'type' => 'organization',
			'email' => 'info@utrecht.nl',
			'phone' => '+31 30 286 00 00',
			'address' => 'Stadsplateau 1, 3521 AZ Utrecht',
			'website' => 'https://www.utrecht.nl',
		]);

		$this->assertStringStartsWith(prefix: "BEGIN:VCARD\r\nVERSION:4.0\r\n", string: $card);
		$this->assertStringContainsString(needle: "FN:Gemeente Utrecht\r\n", haystack: $card);
		$this->assertStringContainsString(needle: "EMAIL:info@utrecht.nl\r\n", haystack: $card);
		$this->assertStringContainsString(needle: "TEL:+31 30 286 00 00\r\n", haystack: $card);
		$this->assertStringContainsString(needle: "ADR:;;Stadsplateau 1\\, 3521 AZ Utrecht;;;;\r\n", haystack: $card);
		$this->assertStringContainsString(needle: "URL:https://www.utrecht.nl\r\n", haystack: $card);
		$this->assertStringEndsWith(suffix: "END:VCARD\r\n", string: $card);
	}

	/**
	 * Empty fields are left out and special characters are escaped.
	 *
	 * @return void
	 */
	public function testEmptyFieldsAreOmittedAndTextIsEscaped(): void {
		$card = (new ClientVcardBuilder())->build(client: ['name' => "A;B,C\nD", 'type' => 'person']);

		$this->assertStringContainsString(needle: "FN:A\\;B\\,C\\nD\r\n", haystack: $card);
		$this->assertStringContainsString(needle: "KIND:individual\r\n", haystack: $card);
		$this->assertStringNotContainsString(needle: 'EMAIL', haystack: $card);
		$this->assertStringNotContainsString(needle: 'ORG', haystack: $card);
	}
}
