/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead list as the PqLeads board draws it: the Closes this month chip,
 * the stage as a coloured pill and the four-segment view switch whose board
 * segment opens the Pipeline page.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { STAGE_COLORS } from '../../src/services/stageColors.js'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const config = manifest.pages.find((page) => page.id === 'Leads').config

describe('lead list board look', () => {
	it('offers Closes this month on open leads due this month', () => {
		const chip = config.quickFilters.find((f) => f.label === 'Closes this month')
		expect(chip.filter).toEqual({
			status: 'open',
			'expectedCloseDate[gte]': '@monthStart',
			'expectedCloseDate[lte]': '@monthEnd',
		})
		expect(chip.showCount).toBe(true)
	})

	it('names the Open lens by a key whose translation is not the key itself', () => {
		// The bar translates the label; "Open" -> "Open" would fall back to the
		// library catalogue's verb "Openen".
		const lens = config.quickFilters[0]
		expect(lens.label).toBe('Open (lead status)')
		const en = JSON.parse(
			readFileSync(resolve(__dirname, '../../l10n/source/en.json'), 'utf8'),
		).translations
		const nl = JSON.parse(
			readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
		).translations
		expect([en[lens.label], nl[lens.label]]).toEqual(['Open', 'Open'])
	})

	it('draws the owner as the 28px grey chip of the Pq boards', () => {
		const owner = config.columns.find((c) => c.key === 'assignee')
		expect(owner.widgetProps).toEqual({ user: true, tone: 'neutral', size: 28 })
	})

	it('draws the stage as a pill coloured per stage', () => {
		const stage = config.columns.find((c) => c.key === 'stage')
		expect(stage.widget).toBe('badge')
		expect(stage.widgetProps.colorMap).toEqual({ ...STAGE_COLORS })
		expect(STAGE_COLORS.gekwalificeerd).toBe('purple')
		expect(STAGE_COLORS.won).toBe('success')
	})

	it('switches between table, cards, the pipeline board and the map', () => {
		const ctx = config
		expect(ctx.viewSwitch).toEqual(['table', 'cards', 'board', 'map'])
		expect(ctx.viewSwitchLinks).toBeUndefined()
		expect(ctx.board.statusField).toBe('stage')
	})

	it('registers the suggested colleagues side card', () => {
		const registry = readFileSync(
			resolve(__dirname, '../../src/registry.js'),
			'utf8',
		)
		expect(registry).toMatch(/RoutingSuggestionWidget: \{\s*kind: 'widget'/)
	})
})
