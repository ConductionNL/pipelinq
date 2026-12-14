// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The score badge, the Leads list cell and the explanation
 * (pipeline-lead-score-call-first). The last specs pin the callers: the
 * list declares the column with the registered widget and a Call first
 * toggle, App.vue registers the widget, the board card mounts the badge and
 * the board table sorts by score, so the badge is actually rendered.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-board-card-shows-the-score-req-lscore-002
 * @spec openspec/specs/lead-management/spec.md#requirement-a-person-can-see-why-a-lead-has-its-score-req-lscore-003
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

/** The settings answer the page carries; a test sets it. */
let pageSettings = null
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) =>
		key === 'settings' && pageSettings !== null ? pageSettings : fallback,
}))

/** A date ten days from now, inside the default 30-day window. */
const SOON = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10)

vi.mock('@nextcloud/vue', () => ({
	NcPopover: {
		name: 'NcPopover',
		render() {
			return h('div', [this.$slots.trigger?.(), this.$slots.default?.()])
		},
	},
}))

let LeadScoreBadge
let LeadScoreCell
let LeadScoreExplanation

beforeAll(async () => {
	globalThis.t = (app, text, vars) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) =>
			vars && key in vars ? String(vars[key]) : whole,
		)
	LeadScoreBadge = (
		await import('../../src/components/leadScore/LeadScoreBadge.vue')
	).default
	LeadScoreCell = (await import('../../src/views/leads/cells/LeadScoreCell.vue'))
		.default
	LeadScoreExplanation = (
		await import('../../src/components/leadScore/LeadScoreExplanation.vue')
	).default
})

const globalMixin = {
	mixins: [{ methods: { t: (...args) => globalThis.t(...args) } }],
}

const read = (p) => readFileSync(resolve(__dirname, '../..', p), 'utf8')

describe('LeadScoreBadge', () => {
	it('shows 92 and tells a screen reader "Score 92, high"', () => {
		const w = mount(LeadScoreBadge, {
			props: { lead: { qualificationScore: 92 }, compact: true },
			global: globalMixin,
		})
		const button = w.find('button')
		expect(button.text()).toBe('92')
		expect(button.attributes('aria-label')).toBe('Score 92, high')
	})

	it('keeps the visible "92 High" inside the accessible name (WCAG 2.5.3, #4427)', () => {
		// axe's label-content-name-mismatch: lowercase, punctuation out,
		// whitespace collapsed, then the visible text must be contained.
		const curate = (text) =>
			text
				.toLowerCase()
				.replace(/[^\p{L}\p{N}\s]/gu, '')
				.replace(/\s+/g, ' ')
				.trim()
		const w = mount(LeadScoreBadge, {
			props: { lead: { qualificationScore: 92 } },
			global: globalMixin,
		})
		const button = w.find('button')
		// The DOM text, not a trimmed join: the space must be in the markup.
		expect(button.element.textContent.replace(/\s+/g, ' ').trim()).toBe(
			'92 High',
		)
		expect(curate(button.attributes('aria-label'))).toContain(
			curate(button.element.textContent),
		)
	})

	it.each([
		[85, 'High'],
		[40, 'Medium'],
		[10, 'Low'],
	])('writes the band of %s as the word %s next to the number', (score, word) => {
		const w = mount(LeadScoreBadge, {
			props: { lead: { qualificationScore: score } },
			global: globalMixin,
		})
		expect(w.find('.lead-score-badge__band').text()).toBe(word)
		expect(w.find('.lead-score-badge__value').text()).toBe(String(score))
	})
})

describe('LeadScoreCell', () => {
	it('shows a dash for a lead saved before the score existed', () => {
		const w = mount(LeadScoreCell, {
			props: { value: null, row: { title: 'Old lead' } },
			global: globalMixin,
		})
		expect(w.text()).toBe('—')
		expect(w.find('button').exists()).toBe(false)
	})

	it('shows the column value with its band', () => {
		const w = mount(LeadScoreCell, {
			props: { value: 55, row: { title: 'Lead' } },
			global: globalMixin,
		})
		expect(w.find('button').text()).toContain('55')
		expect(w.find('button').text()).toContain('Medium')
	})
})

describe('LeadScoreExplanation', () => {
	it('lists the criteria that added points and the total', () => {
		const w = mount(LeadScoreExplanation, {
			props: {
				lead: {
					value: 5000,
					client: 'c-1',
					expectedCloseDate: SOON,
					qualificationScore: 35,
				},
			},
			global: globalMixin,
		})
		const rows = w.findAll('li').map((li) =>
			li
				.findAll('span')
				.map((span) => span.text())
				.join(' '),
		)
		expect(rows).toEqual([
			'Value present +10',
			'Client linked +15',
			'Expected close date within 30 days +10',
		])
		expect(w.find('.lead-score-explanation__total').text()).toContain('35')
		expect(w.find('.lead-score-explanation__drift').exists()).toBe(false)
		expect(w.find('.lead-score-explanation__qualified').exists()).toBe(false)
	})

	it('lists the criteria the admin set and says the lead is qualified', () => {
		pageSettings = {
			config: {
				lead_score_criteria: JSON.stringify({
					criteria: [
						{ id: 'value', enabled: false, points: 10 },
						{ id: 'client', enabled: true, points: 50 },
					],
					valueThreshold: 1000,
					qualifiedFrom: 50,
				}),
			},
		}
		try {
			const w = mount(LeadScoreExplanation, {
				props: {
					lead: { value: 5000, client: 'c-1', qualificationScore: 70 },
				},
				global: globalMixin,
			})
			const rows = w.findAll('li').map((li) =>
				li
					.findAll('span')
					.map((span) => span.text())
					.join(' '),
			)
			expect(rows).toEqual([
				'Value above the threshold +20',
				'Client linked +50',
			])
			expect(w.find('.lead-score-explanation__qualified').text()).toBe(
				'Qualified: 50 points or more',
			)
		} finally {
			pageSettings = null
		}
	})

	it('says so when the stored score differs from the listed total', () => {
		const w = mount(LeadScoreExplanation, {
			props: { lead: { value: 5000, qualificationScore: 60 } },
			global: globalMixin,
		})
		expect(w.find('.lead-score-explanation__drift').exists()).toBe(true)
	})
})

describe('callers', () => {
	it('App.vue registers the lead-score cell widget', () => {
		const app = read('src/App.vue')
		expect(app).toMatch(
			/import LeadScoreCell from '\.\/views\/leads\/cells\/LeadScoreCell\.vue'/,
		)
		expect(app).toMatch(/'lead-score': LeadScoreCell/)
	})

	it('the Leads list has a sortable score column and a Call first toggle', () => {
		const list = read('src/views/leads/LeadList.vue')
		expect(list).toMatch(
			/key: 'qualificationScore',[\s\S]{0,120}widget: 'lead-score',[\s\S]{0,40}sortable: true/,
		)
		// The win chance is its own column, not the lead score.
		expect(list).toMatch(/key: 'winProbability',[\s\S]{0,120}widget: 'progress'/)
		expect(list).toMatch(/Call first/)
		expect(list).toMatch(/CALL_FIRST_SORT/)
		const manifest = JSON.parse(read('src/manifest.json'))
		const leads = manifest.pages.find((p) => p.route === '/leads')
		// The manifest's columns are the ones the page renders. An object
		// column gets no schema defaults, so it sorts only when it says so.
		expect(leads.config.columns).toContainEqual(
			expect.objectContaining({
				key: 'qualificationScore',
				widget: 'lead-score',
				sortable: true,
			}),
		)
		for (const column of leads.config.columns) {
			// winProbability is a `materialise: false` calculation: it is
			// computed on read, so OpenRegister has no stored value to sort on.
			if (typeof column === 'object' && column.key !== 'winProbability') {
				expect(column).toMatchObject({ sortable: true })
			}
		}
	})

	it('the board card mounts the badge for a lead, and the board sorts by score', () => {
		expect(read('src/views/pipeline/PipelineCard.vue')).toMatch(
			/<LeadScoreBadge/,
		)
		const board = read('src/views/pipeline/PipelineBoard.vue')
		expect(board).toMatch(
			/\{ key: 'score', label: this\.t\('pipelinq', 'Score'\) \}/,
		)
		expect(board).toMatch(/compareCallFirst/)
	})
})
