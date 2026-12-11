<?php

/**
 * Pipelinq Iban.
 *
 * Checks an IBAN the way a bank does: country code, two check digits and the
 * account part, mod-97 over the rearranged number (ISO 13616).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Checks an IBAN with the ISO 13616 mod-97 rule.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
 */
class Iban {
	/**
	 * Whether the value is a well-formed IBAN whose check digits add up.
	 *
	 * Spaces are ignored and letters may be lower case, so `nl91 abna 0417 1643 00`
	 * passes as written on a letterhead.
	 *
	 * @param string $value The IBAN as entered.
	 *
	 * @return bool True when the IBAN is valid.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
	 */
	public static function isValid(string $value): bool {
		$iban = strtoupper(str_replace(' ', '', trim($value)));
		if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
			return false;
		}

		$rearranged = substr($iban, 4).substr($iban, 0, 4);
		$remainder  = 0;
		foreach (str_split($rearranged) as $char) {
			$digits = $char;
			if (ctype_alpha($char) === true) {
				$digits = (string) (ord($char) - 55);
			}

			foreach (str_split($digits) as $digit) {
				$remainder = (($remainder * 10) + (int) $digit) % 97;
			}
		}

		return $remainder === 1;
	}//end isValid()
}//end class
