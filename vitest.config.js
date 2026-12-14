// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Vitest configuration for Pipelinq frontend unit tests.
 *
 * This OFFLINE suite (no Nextcloud runtime) targets the PURE, dependency-free
 * client-side helpers that mirror server-authoritative PHP formulas and are
 * used for real-time previews / button-gating before any HTTP round-trip:
 *   • src/services/posTotals.js   — POS line + cart total / BTW computation,
 *     incl/excl price-mode extraction, the per-rate tax breakdown, refund
 *     proportions, and the nl-NL EUR formatter (mirrors PosTransactionService
 *     / PosRefundService).
 *   • the SHARED BSN validator from @conduction/nextcloud-vue — the 11-proef
 *     check + masking (mirrors BsnValidationService). It used to live here as
 *     src/services/bsnValidation.js; the algorithm now belongs to the library,
 *     which owns its tests. What bsnValidation.spec.js checks is the CONTRACT
 *     pipelinq depends on — the exported symbols, the result field names
 *     BrpContactPanel reads, and the error codes it branches on — because those
 *     are what a version bump breaks silently.
 *
 * Every module under test imports nothing, so the environment is `node` and no
 * stubs are needed. That is why the BSN spec imports the validator's STANDALONE
 * module path rather than the package root: the root pulls the whole component
 * set and fails with `No "exports" main defined in @nextcloud/vue`.
 *
 * Vitest only collects tests/vitest/**; the PHPUnit suite under tests/Unit is
 * untouched.
 *
 * ONE spec needs a real DOM: featuresRoadmapComparison.spec.js mounts the
 * Features & roadmap view to prove the four comparison caveats still render.
 * It opts into jsdom per file with a `// @vitest-environment jsdom` pragma
 * rather than switching the whole suite to the heavier environment. The Vue 3
 * SFC plugin and the CSS-noop plugin below are registered unconditionally and
 * are inert for the node-environment specs, which import no `.vue` file.
 */

const path = require('path')
const vue = require('@vitejs/plugin-vue')

/**
 * Side-effect imports of `*.css` from a component library crash Vite's
 * transform pipeline, because those files are produced by a parallel build
 * and are not on disk. Resolve every `.css` id to an empty virtual module so
 * a component spec can mount without ever loading a stylesheet.
 */
const cssNoop = {
	name: 'pipelinq-css-noop',
	enforce: 'pre',
	resolveId(id) {
		if (typeof id === 'string' && /\.css(\?.*)?$/.test(id)) {
			return '\0virtual:css-noop'
		}
		return null
	},
	load(id) {
		if (id === '\0virtual:css-noop') {
			return 'export default {}'
		}
		return null
	},
}

module.exports = {
	plugins: [cssNoop, vue.default ? vue.default() : vue()],
	test: {
		environment: 'node',
		globals: false,
		include: ['tests/vitest/**/*.spec.{js,ts}'],
		// p-queue 10 under jsdom: see the file's header.
		setupFiles: [
			'tests/vitest/setupNodeEvents.js',
			'tests/vitest/setupTranslatePlural.js',
		],
		// Run the two component-library scopes through Vite instead of handing
		// them to Node. Their built modules import their own `.css` files,
		// which Node cannot load, so a spec that mounts a real library page
		// (modulesPage.spec.js mounts the page renderer) died on "Unknown file
		// extension .css" before its first test. Inlined, those imports reach
		// the CSS no-op plugin above.
		server: { deps: { inline: [/@nextcloud\//, /@conduction\//] } },
		exclude: [
			'tests/e2e/**',
			'tests/integration/**',
			'tests/Unit/**',
			'src/**',
			'node_modules/**',
		],
	},
	resolve: {
		alias: [{ find: '@', replacement: path.resolve(__dirname, 'src') }],
		// The library keeps its own nested @nextcloud/dialogs while the app is
		// on a newer major; one copy in the specs lets a vi.mock of the toasts
		// reach the library components the specs mount.
		dedupe: ['@nextcloud/dialogs'],
	},
}
