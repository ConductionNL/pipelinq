/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The setup wizard gates the app on the reporting currency alone and offers no
 * provisioning step.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const { steps } = manifest.setup

describe('the setup wizard gating', () => {
	it('requires the currency step and no other', () => {
		const required = steps.filter((step) => step.required === true)
		expect(required.map((step) => step.id)).toEqual(['currency'])
		expect(required[0].configKey).toBe('currency')
	})

	it('offers no step that runs provision-register', () => {
		expect(JSON.stringify(steps)).not.toContain('provision-register')
		expect(JSON.stringify(manifest.setup)).not.toContain('provision-register')
	})
})
