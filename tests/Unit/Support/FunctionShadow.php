<?php

/**
 * Switchboard for the namespaced function shadows in function-shadows.php.
 *
 * A lib class calls tempnam(), file_get_contents() and the like unqualified, so
 * PHP looks for the function in the class's own namespace first. The shadows in
 * function-shadows.php live there and pass every call straight through to the
 * global function, unless a test has set an override here. That lets a unit
 * test reach the failure branch of a call that cannot fail on a healthy disk
 * (a full temp directory, an unreadable shipped file) without touching the
 * filesystem.
 *
 * Tests set overrides with FunctionShadow::override() and must call
 * FunctionShadow::reset() in tearDown().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Support;

/**
 * Per-test overrides for the namespaced function shadows.
 */
final class FunctionShadow {

	/**
	 * Overrides by function name; each gets the call's arguments and the global function.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Route calls to $name through $override until reset().
	 *
	 * The override receives the call's arguments as an array and a callable
	 * that runs the real global function, so it can fail on one argument and
	 * pass the rest through.
	 *
	 * @param string   $name     The global function's name.
	 * @param callable $override fn(array $args, callable $real): mixed.
	 *
	 * @return void
	 */
	public static function override(string $name, callable $override): void {
		self::$overrides[$name] = $override;
	}//end override()

	/**
	 * Drop every override.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Run a shadowed call: the override when one is set, else the global function.
	 *
	 * @param string            $name The global function's name.
	 * @param array<int, mixed> $args The call's arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $name, array $args): mixed {
		$real = static fn (mixed ...$realArgs): mixed => ('\\' . $name)(...$realArgs);
		if (isset(self::$overrides[$name]) === true) {
			return (self::$overrides[$name])($args, $real);
		}

		return $real(...$args);
	}//end call()
}//end class
