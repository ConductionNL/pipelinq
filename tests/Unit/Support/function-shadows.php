<?php

/**
 * Namespaced pass-through shadows of global functions, switched by FunctionShadow.
 *
 * Loaded from the unit bootstrap, before any lib class runs: PHP caches where an
 * unqualified call resolves the first time it runs, so a shadow declared later
 * would never be seen. Each shadow passes its call straight through to the global
 * function unless a test has set an override with FunctionShadow::override().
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

namespace OCA\Pipelinq\Service\Document {

	use OCA\Pipelinq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Pipelinq\\Service\\Document\\tempnam') === false) {
		/**
		 * Shadow of \tempnam().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function tempnam(mixed ...$args): mixed {
			return FunctionShadow::call('tempnam', $args);
		}
	}

}

namespace OCA\Pipelinq\Adapter {

	use OCA\Pipelinq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Pipelinq\\Adapter\\fopen') === false) {
		/**
		 * Shadow of \fopen().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function fopen(mixed ...$args): mixed {
			return FunctionShadow::call('fopen', $args);
		}
	}

}

namespace OCA\Pipelinq\Service {

	use OCA\Pipelinq\Tests\Unit\Support\FunctionShadow;

	if (function_exists('OCA\\Pipelinq\\Service\\file_get_contents') === false) {
		/**
		 * Shadow of \file_get_contents().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function file_get_contents(mixed ...$args): mixed {
			return FunctionShadow::call('file_get_contents', $args);
		}
	}

	if (function_exists('OCA\\Pipelinq\\Service\\glob') === false) {
		/**
		 * Shadow of \glob().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function glob(mixed ...$args): mixed {
			return FunctionShadow::call('glob', $args);
		}
	}

	if (function_exists('OCA\\Pipelinq\\Service\\function_exists') === false) {
		/**
		 * Shadow of \function_exists().
		 *
		 * @param mixed ...$args The call's arguments.
		 *
		 * @return mixed
		 */
		function function_exists(mixed ...$args): mixed {
			return FunctionShadow::call('function_exists', $args);
		}
	}

}

namespace {

	// Shadows added by the sibling coverage helper live in their own file.
	require_once __DIR__ . '/function-shadows-extra.php';

}
