/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Labels for stored request channel tags (board PqAdmin, Verzoekkanalen). Pins
 * that every default channel (lib/Repair/InitializeSettings.php) has a label,
 * so a default added without one fails here instead of showing its code.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { requestChannelLabel } from '../../src/services/requestChannelLabels.js'

describe('requestChannelLabel', () => {
	it('labels every default request channel', () => {
		const php = readFileSync(
			resolve(__dirname, '../../lib/Repair/InitializeSettings.php'),
			'utf8',
		)
		const block = php.match(/DEFAULT_REQUEST_CHANNELS = \[([\s\S]*?)\];/)
		expect(block).not.toBeNull()
		const defaults = [...block[1].matchAll(/'([^']+)'/g)].map((m) => m[1])
		expect(defaults.length).toBeGreaterThan(0)
		for (const value of defaults) {
			expect(requestChannelLabel(value)).not.toBe(value)
		}
	})

	it('names the defaults in words', () => {
		expect(requestChannelLabel('counter')).toBe('Front desk')
		expect(requestChannelLabel('post')).toBe('Letter')
		expect(requestChannelLabel('phone')).toBe('Phone')
	})

	it('shows a channel an admin added as typed', () => {
		expect(requestChannelLabel('Mijn Zuiddrecht')).toBe('Mijn Zuiddrecht')
		expect(requestChannelLabel(null)).toBe('')
	})
})
