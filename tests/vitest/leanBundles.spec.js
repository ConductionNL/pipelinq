/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The build goes through nextcloud-vue's withLeanBundles, applied last: no
 * cache group takes the modules of async chunks into a chunk every page
 * loads, @nextcloud/vue's index is free of side effects, and css-loader
 * writes no source maps into the JavaScript (PERF-HANDOFF pipelinq main bundle).
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */

import { createRequire } from 'node:module'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const config = require(resolve(__dirname, '../..', 'webpack.config.js'))

/**
 * A stand-in for a webpack chunk.
 *
 * @param {string} name    The chunk name.
 * @param {boolean} initial Whether the chunk can be initial.
 * @return {object} The chunk.
 */
const chunk = (name, initial) => ({ name, canBeInitial: () => initial })

describe('lean bundles', () => {
	const { splitChunks } = config.optimization

	it('keeps the web chat entries out of the shared chunks', () => {
		expect(splitChunks.chunks(chunk('webChat', true))).toBe(false)
		expect(splitChunks.chunks(chunk('webChatWindow', true))).toBe(false)
		expect(splitChunks.chunks(chunk('main', true))).toBe(true)
	})

	it("keeps the Mail-page entry out of every shared chunk, which Mail's page never loads", () => {
		for (const [key, group] of Object.entries(splitChunks.cacheGroups)) {
			if (group === false) {
				continue
			}
			const select = group.chunks ?? splitChunks.chunks
			expect(
				typeof select === 'function'
					? select(chunk('mailCreateDialog', true))
					: select,
				key,
			).toBe(false)
		}
	})

	it('never puts an async chunk into a shared chunk', () => {
		expect(splitChunks.chunks(chunk('lazy-editor', false))).toBe(false)
		for (const [key, group] of Object.entries(splitChunks.cacheGroups)) {
			if (group === false) {
				continue
			}
			const select = group.chunks ?? splitChunks.chunks
			if (typeof select === 'function') {
				expect(select(chunk('lazy-editor', false)), key).toBe(false)
			} else {
				expect(select, key).toBe('initial')
			}
		}
	})

	it("marks @nextcloud/vue's index free of side effects", () => {
		const rule = config.module.rules.find((r) => r.sideEffects === false)
		expect(rule).toBeDefined()
		expect(
			rule.test.test('/app/node_modules/@nextcloud/vue/dist/index.mjs'),
		).toBe(true)
	})

	it('writes no css-loader source maps', () => {
		const cssLoaders = []
		const walk = (rule) => {
			for (const nested of [...(rule.oneOf ?? []), ...(rule.rules ?? [])]) {
				walk(nested)
			}
			const use = Array.isArray(rule.use) ? rule.use : []
			for (const entry of use) {
				if (
					typeof entry === 'object'
					&& /css-loader/.test(entry.loader ?? '')
				) {
					cssLoaders.push(entry)
				}
			}
		}
		config.module.rules.forEach(walk)
		expect(cssLoaders.length).toBeGreaterThan(0)
		for (const entry of cssLoaders) {
			expect(entry.options.sourceMap).toBe(false)
		}
	})
})
