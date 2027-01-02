// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The campaign report's loading: which campaign it opens on, what it says when
 * the campaigns or the report cannot be read, the stored attribution model, and
 * how amounts, counts, percentages and the report period are written.
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-one-campaign-report-page
 */

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({
	fetchCampaigns: vi.fn(),
	fetchCampaignReport: vi.fn(),
}))
vi.mock('../../src/services/campaignsApi.js', () => api)
vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => 'en',
	getLocale: () => 'en',
}))
vi.mock('@nextcloud/vue', () => ({
	NcEmptyContent: {},
	NcLoadingIcon: {},
	NcSelect: {},
}))
vi.mock('vue-material-design-icons/BullhornOutline.vue', () => ({ default: {} }))

let component

beforeAll(async () => {
	component = (await import('../../src/views/marketing/CampaignReport.vue'))
		.default
})

beforeEach(() => {
	api.fetchCampaigns.mockReset()
	api.fetchCampaignReport.mockReset()
})

/**
 * The report as a plain context: data, computed values as getters, methods bound.
 *
 * @param {object} state Data and props to override.
 * @return {object} The context.
 */
function report(state = {}) {
	const ctx = {
		...component.data(),
		campaignId: '',
		$route: { query: {} },
		...state,
	}
	ctx.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))
	for (const [name, def] of Object.entries(component.computed)) {
		Object.defineProperty(ctx, name, {
			get: () => def.call(ctx),
			configurable: true,
		})
	}
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

describe('load', () => {
	it('opens on the campaign the address names, else the first one, and reads its report', async () => {
		api.fetchCampaigns.mockResolvedValue([
			{ id: 'c1', name: 'Spring' },
			{ id: 'c2', name: 'Autumn' },
		])
		api.fetchCampaignReport.mockResolvedValue({ campaign: {} })

		const named = report({ $route: { query: { campaign: 'c2' } } })
		await named.load()
		expect(named.campaign).toEqual({ id: 'c2', label: 'Autumn' })
		expect(api.fetchCampaignReport).toHaveBeenCalledWith('c2')

		const first = report({ $route: { query: { campaign: 'gone' } } })
		await first.load()
		expect(first.campaign.id).toBe('c1')
		expect(first.loading).toBe(false)
	})

	it('stops with nothing to show when there are no campaigns', async () => {
		api.fetchCampaigns.mockResolvedValue([])
		const ctx = report()

		await ctx.load()

		expect(ctx.campaign).toBeNull()
		expect(api.fetchCampaignReport).not.toHaveBeenCalled()
		expect(ctx.loading).toBe(false)
	})

	it('reads the report of its own campaign without listing the others when embedded', async () => {
		api.fetchCampaignReport.mockResolvedValue({ campaign: {} })
		const ctx = report({ campaignId: 'c9' })

		await ctx.load()

		expect(api.fetchCampaigns).not.toHaveBeenCalled()
		expect(api.fetchCampaignReport).toHaveBeenCalledWith('c9')
	})

	it('says why the campaigns could not be listed, with the server reason when it gave one', async () => {
		api.fetchCampaigns.mockRejectedValueOnce(new Error('offline'))
		const plain = report()
		await plain.load()
		expect(plain.error).toBe('Could not load the campaigns.')
		expect(plain.campaigns).toEqual([])

		api.fetchCampaigns.mockRejectedValueOnce({
			response: { data: { error: 'Not allowed' } },
		})
		const refused = report()
		await refused.load()
		expect(refused.error).toBe('Not allowed')
	})
})

describe('fetchReport', () => {
	it('takes the attribution model the campaign stores', async () => {
		api.fetchCampaignReport.mockResolvedValue({
			campaign: { defaultModel: 'first' },
		})
		const ctx = report({ campaign: { id: 'c1' } })
		ctx.model = ctx.modelOptions[1]

		await ctx.fetchReport()

		expect(ctx.model.model).toBe('first')
	})

	it('keeps the model when the stored one is unknown, and does nothing without a campaign', async () => {
		api.fetchCampaignReport.mockResolvedValue({
			campaign: { defaultModel: 'mystery' },
		})
		const ctx = report({ campaign: { id: 'c1' } })
		ctx.model = ctx.modelOptions[1]
		await ctx.fetchReport()
		expect(ctx.model.model).toBe(ctx.modelOptions[1].model)

		const none = report()
		await none.fetchReport()
		expect(api.fetchCampaignReport).toHaveBeenCalledTimes(1)
	})

	it('drops the report and says why when it cannot be read', async () => {
		api.fetchCampaignReport.mockRejectedValueOnce(new Error('offline'))
		const ctx = report({ campaign: { id: 'c1' }, report: { old: true } })
		await ctx.fetchReport()
		expect(ctx.report).toBeNull()
		expect(ctx.error).toBe('Could not load the campaign report.')

		api.fetchCampaignReport.mockRejectedValueOnce({
			response: { data: { error: 'No such campaign' } },
		})
		await ctx.fetchReport()
		expect(ctx.error).toBe('No such campaign')
		expect(ctx.loading).toBe(false)
	})
})

describe('how figures are written', () => {
	it('writes money with two decimals, and "Not recorded" rather than zero for no cost or count', () => {
		const ctx = report()

		expect(ctx.money(1234.5)).toBe('€ 1,234.50')
		expect(ctx.money(null)).toBe('€ 0.00')
		expect(ctx.moneyOrAbsent(0)).toBe('€ 0.00')
		expect(ctx.moneyOrAbsent(null)).toBe('Not recorded')
		expect(ctx.moneyOrAbsent(undefined)).toBe('Not recorded')
		expect(ctx.countOrAbsent(0)).toBe('0')
		expect(ctx.countOrAbsent(null)).toBe('Not recorded')
		expect(ctx.percent(0.1234)).toBe('12.3%')
		expect(ctx.percent(null)).toBe('0.0%')
	})

	it('writes the period with the year once, or on both ends when it crosses a year', () => {
		const within = report({
			report: { window: { from: '2026-09-28', to: '2026-10-07' } },
		})
		expect(within.windowText).toMatch(/^28 \p{L}+ to 7 \p{L}+ 2026$/u)
		expect(within.windowText.match(/2026/g)).toHaveLength(1)

		const across = report({
			report: { window: { from: '2025-12-20', to: '2026-01-05' } },
		})
		expect(across.windowText.match(/202\d/g)).toEqual(['2025', '2026'])

		expect(report().windowText).toBe('')
		expect(
			report({ report: { window: { from: 'nonsense', to: '2026-01-05' } } })
				.windowText,
		).toBe('')
	})
})
