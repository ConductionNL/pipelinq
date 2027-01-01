// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An open lead past its expected close date is marked on its row. The Leads
 * list is a declared index page, so the mark is its `rowClass` rule, evaluated
 * here with the library's own compiler, and the accent is in the app
 * stylesheet as an inset box-shadow.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { compileRowClass } from '../../node_modules/@conduction/nextcloud-vue/src/utils/rowClassRules.js'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const leads = manifest.pages.find((page) => page.id === 'Leads')
const rowClassFor = compileRowClass(leads.config.rowClass)

describe('Leads overdue row', () => {
	it('marks an open lead past its close date', () => {
		expect(
			rowClassFor({ status: 'open', expectedCloseDate: '2020-01-01' }),
		).toBe('lead-overdue')
	})

	it('does not mark a won or lost lead past its close date', () => {
		expect(rowClassFor({ status: 'won', expectedCloseDate: '2020-01-01' })).toBe(
			'',
		)
		expect(
			rowClassFor({ status: 'lost', expectedCloseDate: '2020-01-01' }),
		).toBe('')
	})

	it('does not mark an open lead whose close date is ahead or unset', () => {
		expect(
			rowClassFor({ status: 'open', expectedCloseDate: '2999-01-01' }),
		).toBe('')
		expect(rowClassFor({ status: 'open' })).toBe('')
	})

	it('draws the accent as an inset box-shadow in the app stylesheet', () => {
		const css = readFileSync(
			resolve(__dirname, '../../src/assets/app.css'),
			'utf8',
		)
		expect(css).toMatch(
			/\.lead-overdue:not\(\.cn-table-row--selected\)\s*\{\s*box-shadow: inset 3px 0 0 0 var\(--color-element-error\);/,
		)
	})
})
