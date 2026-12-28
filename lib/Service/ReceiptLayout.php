<?php

/**
 * Pipelinq ReceiptLayout.
 *
 * The width and variant a plain-text receipt is rendered in.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The layout width of a receipt and whether it is the legal-invoice variant.
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md
 */
final class ReceiptLayout {
	/**
	 * Constructor.
	 *
	 * @param int  $width   The layout width in characters.
	 * @param bool $invoice Whether this is an invoice.
	 */
	public function __construct(
		public readonly int $width,
		public readonly bool $invoice,
	) {
	}//end __construct()

	/**
	 * A left label and a right-aligned value on one line, at least one space apart.
	 *
	 * @param string $left  The left label.
	 * @param string $right The right value.
	 *
	 * @return string The row.
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md
	 */
	public function row(string $left, string $right): string {
		$space = ($this->width - mb_strlen($left) - mb_strlen($right));
		if ($space < 1) {
			$space = 1;
		}

		return $left . str_repeat(' ', $space) . $right;
	}//end row()

	/**
	 * A label and a right-aligned value that stays within the layout width.
	 *
	 * The label wraps onto further lines when it is longer than the room left beside the
	 * value; the value stays right-aligned on the first line.
	 *
	 * @param string $left  The left label.
	 * @param string $right The right value.
	 *
	 * @return array<int, string> The lines, none wider than the layout width.
	 *
	 * @spec openspec/specs/pos-receipt-engine/spec.md
	 */
	public function wrappedRow(string $left, string $right): array {
		$room = ($this->width - mb_strlen($right) - 1);
		if ($room < 1 || mb_strlen($left) <= $room) {
			return [$this->row(left: $left, right: $right)];
		}

		$first     = $this->takeLine(text: $left, room: $room);
		$remainder = ltrim(mb_substr($left, mb_strlen($first)));
		$lines     = [$this->row(left: rtrim($first), right: $right)];
		while ($remainder !== '') {
			$piece     = $this->takeLine(text: $remainder, room: $this->width);
			$lines[]   = rtrim($piece);
			$remainder = ltrim(mb_substr($remainder, mb_strlen($piece)));
		}

		return $lines;
	}//end wrappedRow()

	/**
	 * The longest start of the text that fits the room, cut at a space when it has one.
	 *
	 * @param string $text The text to cut.
	 * @param int    $room The room in characters.
	 *
	 * @return string The start of the text.
	 */
	private function takeLine(string $text, int $room): string {
		if (mb_strlen($text) <= $room) {
			return $text;
		}

		$head  = mb_substr($text, 0, $room);
		$space = mb_strrpos($head, ' ');
		if ($space !== false && $space > 0) {
			return mb_substr($head, 0, $space);
		}

		return $head;
	}//end takeLine()
}//end class
