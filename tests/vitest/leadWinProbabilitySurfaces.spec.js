// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The win probability on the Leads list, the lead page and the pipeline
 * board: each asks OpenRegister for `_extend[]=calculations`, because
 * `winProbability` is a `materialise: false` calculation, and each shows that
 * number as the win chance, while the lead score keeps its own label.
 *
 * @spec openspec/changes/lead-win-probability-recency/specs/lead-scoring-win-probability/spec.md#requirement-win-probability-is-surfaced-on-the-pipeline-list-and-deal-detail
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnIndexPage: {},
	openRowTarget: vi.fn(),
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/vue', () => ({ NcActionButton: {}, NcActions: {} }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({ config: {} }),
}))
vi.mock('../../src/components/leadScore/LeadScoreBadge.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/AssigneePickerDialog.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/PriorityPickerDialog.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/StagePickerDialog.vue', () => ({ default: {} }))
vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'pieter', displayName: 'Pieter Jansen' }),
}))
vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(() => Promise.resolve({ data: { ocs: { data: [] } } })) },
}))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (p) => p }))

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((p) => p.id === id)
function widget(pageId, widgetId) {
	return page(pageId).config.widgets.find((w) => w.id === widgetId)
}

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, key) => vars[key] ?? m)
	globalThis.n = (app, one, more, count) =>
		(count === 1 ? one : more).replace('%n', count)
})

describe('the Leads list', () => {
	it('reads the win chance from winProbability and asks for the calculations', () => {
		const columns = page('Leads').config.columns
		const winChance = columns.find((column) => column.label === 'Win chance')
		expect(winChance.key).toBe('winProbability')
		expect(page('Leads').config.extend).toContain('calculations')
	})

	it('does not call the lead score win chance', () => {
		const columns = page('Leads').config.columns
		expect(
			columns.find((column) => column.key === 'qualificationScore').label,
		).toBe('Score')
		for (const column of page('Leads').config.columns) {
			if (typeof column === 'object' && column.label === 'Win chance') {
				expect(column).toMatchObject({
					key: 'winProbability',
					widget: 'progress',
				})
			}
		}
		expect(page('Leads').config.extend).toContain('calculations')
	})
})

describe('the lead page', () => {
	it('reads the record with the calculations', () => {
		expect(page('LeadDetail').config.extend).toEqual(['calculations'])
	})

	it('shows winProbability as the win chance in the Deal data and the side card', () => {
		const deal = widget('LeadDetail', 'lead-deal').content
		expect(deal.include).toContain('winProbability')
		expect(deal.include).not.toContain('qualificationScore')
		expect(deal.overrides.winProbability).toMatchObject({
			label: 'Win chance',
			editable: false,
		})
		expect(widget('LeadDetail', 'side-win-chance').content.fields[0].path).toBe(
			'winProbability',
		)
	})
})

describe('the lead lists on the client and contact pages', () => {
	it.each([
		['ClientDetail', 'client-leads'],
		['ContactDetail', 'contact-deals'],
	])(
		'%s asks for the calculations its Win chance column reads',
		(pageId, widgetId) => {
			const content = widget(pageId, widgetId).content
			expect(content.extend).toEqual(['calculations'])
			const winChance = content.columns.find(
				(column) => column.label === 'Win chance',
			)
			expect(winChance.key).toBe('winProbability')
		},
	)
})
