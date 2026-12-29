// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead list takes its stages from the default LEAD pipeline. A request
 * board marked default (Vragen en meldingen) is not a lead pipeline, so the
 * lead list must not read its stages.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'
import { defaultPipelineFor } from '../../src/services/pipelineUtils.js'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnIndexPage: {},
	openRowTarget: vi.fn(),
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/services/requestHeaders.js', () => ({
	jsonRequestHeaders: () => ({ Accept: 'application/json' }),
}))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({}),
}))

const requests = {
	id: 'p-req',
	title: 'Vragen en meldingen',
	isDefault: true,
	propertyMappings: [{ schemaSlug: 'request' }],
	stages: [{ name: 'Nieuw' }],
}
const sales = {
	id: 'p-sales',
	title: 'Verkoop',
	isDefault: false,
	propertyMappings: [{ schemaSlug: 'lead' }],
	stages: [{ name: 'Gekwalificeerd' }],
}
const salesDefault = { ...sales, id: 'p-sales-2', isDefault: true }
const unscoped = { id: 'p-any', title: 'Algemeen', isDefault: false, stages: [] }

let list

beforeAll(async () => {
	globalThis.t = (app, text) => text
	list = (await import('../../src/views/leads/LeadList.vue')).default
})

describe('the default lead pipeline', () => {
	it('is the default among lead pipelines, else the first lead pipeline', () => {
		expect(defaultPipelineFor([requests, sales], 'lead')).toBe(sales)
		expect(defaultPipelineFor([requests, sales, salesDefault], 'lead')).toBe(
			salesDefault,
		)
		expect(defaultPipelineFor([requests, unscoped], 'lead')).toBe(unscoped)
		expect(defaultPipelineFor([requests], 'lead')).toBeNull()
		expect(defaultPipelineFor('nope', 'lead')).toBeNull()
	})

	it("gives the lead list the lead pipeline's stages, not the request board's", async () => {
		const ctx = {
			objectStore: {
				fetchCollection: vi.fn().mockResolvedValue([requests, sales]),
			},
			defaultPipelineId: null,
			stages: [],
			fetchOpenLeadPipelines: vi.fn(),
		}
		ctx.openingPipeline = list.methods.openingPipeline.bind(ctx)
		await list.methods.loadDefaultPipeline.call(ctx)
		expect(ctx.fetchOpenLeadPipelines).not.toHaveBeenCalled()
		expect(ctx.defaultPipelineId).toBe('p-sales')
		expect(ctx.stages).toEqual(sales.stages)
	})

	it('opens where the open leads are when a default lead pipeline is empty (REQ-RAF-021)', async () => {
		const shipped = {
			id: 'p-shipped',
			title: 'Sales',
			isDefault: true,
			propertyMappings: [{ schemaSlug: 'lead' }],
			stages: [{ name: 'New' }],
		}
		const demo = {
			id: 'p-demo',
			title: '[Demo] Sales pipeline',
			isDefault: true,
			propertyMappings: [{ schemaSlug: 'lead' }],
			stages: [{ name: 'Lead' }],
		}
		const ctx = {
			objectStore: {
				fetchCollection: vi
					.fn()
					.mockResolvedValue([requests, shipped, demo, sales]),
			},
			defaultPipelineId: null,
			stages: [],
			fetchOpenLeadPipelines: vi
				.fn()
				.mockResolvedValue([
					{ pipeline: 'p-demo' },
					{ pipeline: 'p-demo' },
					{ pipeline: 'p-sales' },
					{ pipeline: 'p-sales' },
					{ pipeline: 'p-sales' },
				]),
		}
		ctx.openingPipeline = list.methods.openingPipeline.bind(ctx)
		await list.methods.loadDefaultPipeline.call(ctx)
		// the default pipeline with open leads wins over a busier non-default one, as on the board
		expect(ctx.defaultPipelineId).toBe('p-demo')
		expect(ctx.stages).toEqual(demo.stages)
	})

	it('keeps the default lead pipeline when no lead is open', async () => {
		const ctx = { fetchOpenLeadPipelines: vi.fn().mockResolvedValue([]) }
		const chosen = await list.methods.openingPipeline.call(ctx, [
			sales,
			salesDefault,
		])
		expect(chosen).toBe(salesDefault)
	})

	it("reads only the open leads' pipeline field, and none without a lead type", async () => {
		globalThis.fetch = vi.fn().mockResolvedValue({
			ok: true,
			json: async () => ({ results: [{ pipeline: 'p-sales' }] }),
		})
		const none = await list.methods.fetchOpenLeadPipelines.call({
			objectStore: { objectTypeRegistry: {} },
		})
		expect(none).toEqual([])
		expect(globalThis.fetch).not.toHaveBeenCalled()
		const leads = await list.methods.fetchOpenLeadPipelines.call({
			objectStore: {
				objectTypeRegistry: { lead: { register: 'r', schema: 's' } },
			},
		})
		expect(leads).toEqual([{ pipeline: 'p-sales' }])
		expect(globalThis.fetch.mock.calls[0][0]).toContain(
			'/apps/openregister/api/objects/r/s?status=open&_fields=pipeline&_limit=500',
		)
	})
})
