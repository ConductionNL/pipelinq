<?php

/**
 * Pipelinq VcardWrite.
 *
 * The vCard properties to write and the card they update, if any.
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
 * @spec openspec/specs/contacts-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The vCard properties of one write and the UID of the card it updates.
 *
 * @spec openspec/specs/contacts-sync/spec.md
 */
final class VcardWrite {
	/**
	 * The object id a fresh UID is derived from when the linked card is gone; null keeps the UID.
	 *
	 * @var string|null
	 */
	public private(set) ?string $mintKey = null;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $properties  The vCard properties.
	 * @param string|null          $existingUid The linked card UID, if any.
	 */
	public function __construct(
		public readonly array $properties,
		public readonly ?string $existingUid,
	) {
	}//end __construct()

	/**
	 * The same write, minting a fresh UID from this object id when the linked card is gone.
	 *
	 * @param string $objectId The Pipelinq object id; empty keeps the UID.
	 *
	 * @return self The write with the key set.
	 */
	public function withMintKey(string $objectId): self {
		$copy = clone $this;
		if ($objectId !== '') {
			$copy->mintKey = $objectId;
		}

		return $copy;
	}//end withMintKey()

	/**
	 * The UID of the replacement for a linked card that is gone.
	 *
	 * Derived from the object id and the stale UID, so a save whose store-back
	 * failed finds the card it made (by URI) instead of making a second one.
	 *
	 * @return string The new UID (name-based, version 5 layout), different from the stale one.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function freshUid(): string {
		$hex = substr(sha1('pipelinq-contact:'.$this->mintKey.':'.$this->existingUid), 0, 32);
		$variant = dechex((hexdec($hex[16]) & 0x3) | 0x8);
		return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-5'.substr($hex, 13, 3).'-'.$variant.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
	}//end freshUid()

	/**
	 * Whether the write updates a linked card.
	 *
	 * @return bool True when a non-empty UID is linked.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function isLinked(): bool {
		return $this->existingUid !== null && $this->existingUid !== '';
	}//end isLinked()
}//end class
