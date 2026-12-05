<?php

/**
 * Test stub for OCA\OpenRegister\Service\ReadOnlyStamp.
 *
 * The method surface mirrors the real class
 * (openregister/lib/Service/ReadOnlyStamp.php) exactly: parameter names,
 * order, types and defaults, and the same scope behaviour, so a test can ask
 * whether a save ran inside the stamp.
 *
 * Loaded via Composer's autoload-dev PSR-4 mapping
 * ("OCA\\OpenRegister\\" => "tests/Stubs/"); a no-op when the real openregister
 * app is present (class_exists guard).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

if (class_exists(ReadOnlyStamp::class) === false) {
	/**
	 * Stub class for ReadOnlyStamp — used only in standalone unit tests.
	 */
	final class ReadOnlyStamp {

		/**
		 * The open stamps, innermost last.
		 *
		 * @var list<array{uuid: string, properties: array<string, true>}>
		 */
		private static array $frames = [];

		/**
		 * Static scope holder.
		 */
		private function __construct() {
		}//end __construct()

		/**
		 * Run a callable while the named fields of one object may be stamped.
		 *
		 * @param string       $uuid       The object the engine writes.
		 * @param list<string> $properties The top-level fields the engine owns on it.
		 * @param callable     $operation  The write.
		 *
		 * @return mixed Whatever the callable returns.
		 */
		public static function run(string $uuid, array $properties, callable $operation) {
			$names = [];
			foreach ($properties as $property) {
				if ($property !== '') {
					$names[$property] = true;
				}
			}

			self::$frames[] = ['uuid' => $uuid, 'properties' => $names];

			try {
				return $operation();
			} finally {
				array_pop(self::$frames);
			}
		}//end run()

		/**
		 * Whether an open stamp lets this field of this object skip readOnly.
		 *
		 * @param string|null $uuid     The object being written.
		 * @param string      $property The top-level field.
		 *
		 * @return bool
		 */
		public static function allows(?string $uuid, string $property): bool {
			if ($uuid === null || $uuid === '') {
				return false;
			}

			foreach (self::$frames as $frame) {
				if ($frame['uuid'] === $uuid && isset($frame['properties'][$property]) === true) {
					return true;
				}
			}

			return false;
		}//end allows()
	}//end class
}//end if
