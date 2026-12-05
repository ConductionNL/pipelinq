<?php

/**
 * OpenRegister's identifier match, as a consuming app sees it.
 *
 * The canonical file is lib/Contract/IdentifierMatchInterface.php in
 * OpenRegister (openregister#11450). Declared here only when the real
 * interface is absent, so pipelinq's unit tests can load it.
 *
 * @license EUPL-1.2
 * @copyright Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

if (interface_exists(IdentifierMatchInterface::class, false) === false) {
	/**
	 * Which rows of a semantic kind carry an identifying number: only where they live and their name.
	 */
	interface IdentifierMatchInterface {

		/**
		 * The property-level annotation that names the identifying-number property.
		 */
		public const ANNOTATION = 'x-openregister-identifier';

		/**
		 * The identifier kinds a property may declare.
		 */
		public const KINDS = ['bsn', 'kvk', 'phone'];

		/**
		 * The rows of the kinds' implementing schemas whose annotated property equals the value.
		 *
		 * @param string             $identifier One of self::KINDS.
		 * @param string             $value      The number, exactly as stored.
		 * @param array<int, string> $kindUris   The semantic kinds to search.
		 * @param string             $callingApp The app that asks; a reveal-only match is logged against it.
		 *
		 * @return list<array{app: string, register: string, schema: string, id: string, displayName: string}>
		 */
		public function findByIdentifier(string $identifier, string $value, array $kindUris, string $callingApp=''): array;
	}//end interface
}//end if
