/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The commercial and operational dashboards format every amount in the
 * currency the administrator chose in setup (the `currency` app config), never
 * in a literal one.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-002-configured-currency-drives-reporting
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const DASHBOARDS = ['Dashboard', 'OperationalDashboard']

/**
 * Every object in a tree that formats a value as currency.
 *
 * @param {*} node The tree.
 * @param {object[]} found The formats found so far.
 * @return {object[]} The currency formats.
 */
function currencyFormats(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => currencyFormats(child, found))
	} else if (node && typeof node === 'object') {
		if (node.style === 'currency') {
			found.push(node)
		}
		Object.values(node).forEach((child) => currencyFormats(child, found))
	}
	return found
}

describe('the dashboards format amounts in the configured currency', () => {
	it('reads the currency setup stores from the app config', () => {
		const setupFields = JSON.stringify(manifest.setup)
		expect(setupFields).toContain('"configKey":"currency"')
	})

	it.each(DASHBOARDS)('%s formats every amount with @config.currency', (id) => {
		const page = manifest.pages.find((candidate) => candidate.id === id)
		expect(page.type).toBe('dashboard')

		const formats = currencyFormats(page.config)

		expect(formats.length).toBeGreaterThan(0)
		expect(formats.map((format) => format.currency)).toEqual(
			formats.map(() => '@config.currency'),
		)
	})
})
