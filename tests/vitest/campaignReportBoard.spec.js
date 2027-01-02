// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The campaign report page is a declared dashboard whose body is the report
 * section: no routed custom page, and the section draws no page heading of
 * its own (the manifest title is the page's heading).
 *
 * @spec openspec/changes/declarative-pages-g3-2-campaign-report-page/specs/marketing-campaigns/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/services/campaignsApi.js', () => ({
	fetchCampaignReport: vi.fn(async () => ({
		campaign: { id: 'c1', name: 'Webinar', defaultModel: 'linear' },
		window: { from: '2026-10-01', to: '2026-11-14' },
		channels: [],
		leads: [],
		models: {},
		cost: null,
	})),
	fetchCampaigns: vi.fn(async () => [{ id: 'c1', name: 'Webinar' }]),
	listCampaigns: vi.fn(async () => [{ id: 'c1', name: 'Webinar' }]),
}))
vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	getLanguage: () => 'en',
}))
vi.mock('@nextcloud/vue', () => ({
	NcEmptyContent: { template: '<div />' },
	NcLoadingIcon: { template: '<i />' },
	NcNoteCard: { template: '<div><slot /></div>' },
	NcSelect: { template: '<div class="nc-select" />' },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnStatusBadge: { props: ['label'], template: '<span>{{ label }}</span>' },
}))

globalThis.t = (_app, text) => text
const { default: CampaignReport } =
	await import('../../src/views/marketing/CampaignReport.vue')

const root = path.resolve(__dirname, '../..')

/**
 * @return {object} The CampaignReportPage entry of the manifest fragment.
 */
function campaignReportPage() {
	const fragment = JSON.parse(
		fs.readFileSync(
			path.join(root, 'src/manifest.d/78-marketing-campaigns.json'),
			'utf8',
		),
	)
	return fragment.pages.find((page) => page.id === 'CampaignReportPage')
}

describe('the campaign report as a declared page', () => {
	it('is a dashboard page at /reports/campaign with the report as its one body section', () => {
		const page = campaignReportPage()
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/reports/campaign')
		expect(page.component).toBeUndefined()
		expect(page.config.documentationUrl).toBeTruthy()
		expect(page.config.bodyWidgets).toEqual([
			{
				id: 'campaign-report',
				component: 'CampaignReportSection',
				placement: 'after-grid',
			},
		])
	})

	it('registers the report as a section and no longer as a routed page', () => {
		const registry = fs.readFileSync(path.join(root, 'src/registry.js'), 'utf8')
		expect(registry).toMatch(
			/CampaignReportSection: \{\s*kind: 'section',\s*component: CampaignReportView/,
		)
		expect(registry).not.toMatch(/\bCampaignReportView: \{/)
	})

	it('draws no page heading of its own when it is the page body', async () => {
		const wrapper = mount(CampaignReport, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()
		expect(wrapper.find('h2').exists()).toBe(false)
		expect(wrapper.find('[data-testid="campaign-report-picker"]').exists()).toBe(
			true,
		)
	})

	it('keeps its own heading when it is a section of one campaign', async () => {
		const wrapper = mount(CampaignReport, {
			props: { campaignId: 'c1' },
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()
		expect(wrapper.find('h3').text()).toBe('Campaign report')
	})
})
