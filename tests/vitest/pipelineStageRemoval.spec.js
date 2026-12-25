// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Removing a stage that holds items (pipeline scenario 19): the pipeline form
 * warns how many items the stage has and where they go, removes it only on
 * confirmation, and moves the items to the previous stage (the new first stage
 * when the first is removed) before the pipeline is saved.
 *
 * @spec openspec/specs/pipeline/spec.md
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.OC = { requestToken: 'token' }
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.n = (app, one, many, count, vars = {}) =>
		globalThis
			.t(app, count === 1 ? one : many, vars)
			.replace('%n', String(count))
})

const store = vi.hoisted(() => ({
	objectTypeRegistry: {
		lead: { register: 'r1', schema: 's-lead' },
		ticket: { register: 'r1', schema: 's-ticket' },
	},
	saveObject: vi.fn(async (type, payload) => payload),
}))

const stub = (name) => ({ name, render: () => null })
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: stub('CnDialog') }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('NcButton'),
	NcCheckboxRadioSwitch: stub('NcCheckboxRadioSwitch'),
	NcSelect: stub('NcSelect'),
	NcTextField: stub('NcTextField'),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('vuedraggable', () => ({ default: stub('Draggable') }))
vi.mock('../../src/services/viewService.js', () => ({
	getViews: vi.fn(async () => []),
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => store }))

const { default: PipelineFormDialog } =
	await import('../../src/dialogs/PipelineFormDialog.vue')
const { itemsInStage, moveItems, stageMappings, stageToMoveTo } =
	await import('../../src/services/stageRemoval.js')

const pipeline = {
	id: 'p1',
	title: 'Sales',
	stages: [
		{ name: 'New', order: 0 },
		{ name: 'Contacted', order: 1 },
		{ name: 'Qualified', order: 2 },
		{ name: 'Won', order: 3, isClosed: true, isWon: true },
	],
	propertyMappings: [{ schemaSlug: 'lead', columnProperty: 'stage' }],
}

/** The stored items, per object list path. */
let rows = {}

beforeEach(() => {
	store.saveObject.mockClear()
	rows = {}
	globalThis.fetch = vi.fn(async (url) => {
		const [path, query] = url.split('?')
		const params = new URLSearchParams(query)
		const list = (rows[path] || []).filter(
			(row) => row.stage === params.get('stage'),
		)
		return { ok: true, json: async () => ({ results: list }) }
	})
})

/**
 * @param {object} props The dialog's props.
 * @return {Promise<object>} The mounted dialog.
 */
async function mountDialog(props = {}) {
	const w = shallowMount(PipelineFormDialog, {
		props,
		global: { mocks: { t: globalThis.t, n: globalThis.n } },
	})
	await flushPromises()
	return w
}

describe('stageRemoval service', () => {
	it('moves to the stage before, or to the new first stage when the first goes', () => {
		const stages = [{ name: 'A' }, { name: 'B' }, { name: 'C' }]
		expect(stageToMoveTo(stages, 2).name).toBe('B')
		expect(stageToMoveTo(stages, 0).name).toBe('B')
		expect(stageToMoveTo([{ name: 'A' }], 0)).toBe(null)
	})

	it("reads the pipeline's schemas, else leads and requests on the stage", () => {
		expect(
			stageMappings({
				propertyMappings: [
					{ schemaSlug: 'request', columnProperty: 'status' },
					{ schemaSlug: 'lead' },
				],
			}),
		).toEqual([
			{ schemaSlug: 'request', columnProperty: 'status' },
			{ schemaSlug: 'lead', columnProperty: 'stage' },
		])
		expect(stageMappings({})).toEqual([
			{ schemaSlug: 'lead', columnProperty: 'stage' },
			{ schemaSlug: 'request', columnProperty: 'stage' },
		])
	})

	it("lists the pipeline's items in the stage, tickets narrowed to their type", async () => {
		rows['/apps/openregister/api/objects/r1/s-lead'] = [
			{ id: 'l1', stage: 'Qualified' },
			{ id: 'l2', stage: 'New' },
		]
		rows['/apps/openregister/api/objects/r1/s-ticket'] = [
			{ id: 't1', stage: 'Qualified' },
		]
		const found = await itemsInStage(store, { id: 'p1' }, 'Qualified')
		expect(found.map((f) => [f.objectType, f.item.id])).toEqual([
			['lead', 'l1'],
			['ticket', 't1'],
		])
		const ticketCall = globalThis.fetch.mock.calls.find(([url]) =>
			url.includes('s-ticket'),
		)[0]
		expect(new URLSearchParams(ticketCall.split('?')[1]).get('ticketType')).toBe(
			'request',
		)
	})

	it('asks for the pipeline and the stage, up to 500 items', async () => {
		await itemsInStage(store, { id: 'p1' }, 'Qualified')
		const query = new URLSearchParams(
			globalThis.fetch.mock.calls[0][0].split('?')[1],
		)
		expect(query.get('pipeline')).toBe('p1')
		expect(query.get('stage')).toBe('Qualified')
		expect(query.get('_limit')).toBe('500')
		expect(query.has('ticketType')).toBe(false)
	})

	it('names the stage and the status when the list is refused', async () => {
		globalThis.fetch = vi.fn(async () => ({ ok: false, status: 503 }))
		await expect(itemsInStage(store, { id: 'p1' }, 'Qualified')).rejects.toThrow(
			'items of stage Qualified: 503',
		)
	})

	it('keeps only rows on the stage and treats a missing list as empty', async () => {
		let call = 0
		globalThis.fetch = vi.fn(async () => {
			call += 1
			return {
				ok: true,
				json: async () =>
					call === 1
						? {
								results: [
									{ id: 'a', stage: 'Qualified' },
									{ id: 'b', stage: 'New' },
									null,
								],
							}
						: { results: { id: 'x' } },
			}
		})
		const found = await itemsInStage(store, { id: 'p1' }, 'Qualified')
		expect(found.map((f) => f.item.id)).toEqual(['a'])
	})

	it("moves each item with the stage's order, and stops at a refusal", async () => {
		const items = [
			{
				objectType: 'lead',
				columnProperty: 'stage',
				item: { id: 'l1', stage: 'Qualified', title: 'X' },
			},
		]
		expect(await moveItems(store, items, { name: 'Contacted', order: 1 })).toBe(
			true,
		)
		expect(store.saveObject).toHaveBeenCalledWith('lead', {
			id: 'l1',
			stage: 'Contacted',
			stageOrder: 1,
			title: 'X',
		})
		store.saveObject.mockResolvedValueOnce(null)
		expect(await moveItems(store, items, { name: 'Contacted', order: 1 })).toBe(
			false,
		)
	})
})

describe('PipelineFormDialog removes a stage with items (pipeline 19)', () => {
	it('warns, removes on confirmation and moves the items to the previous stage on save', async () => {
		rows['/apps/openregister/api/objects/r1/s-lead'] = Array.from(
			{ length: 5 },
			(_, i) => ({ id: `l${i}`, stage: 'Qualified' }),
		)
		const w = await mountDialog({ pipeline })
		await w.vm.removeStage(2)
		expect(w.vm.form.stages.map((s) => s.name)).toEqual([
			'New',
			'Contacted',
			'Qualified',
			'Won',
		])
		expect(w.vm.removalWarning).toBe(
			'This stage has 5 items. They will be moved to the previous stage (Contacted).',
		)
		w.vm.confirmRemoval()
		expect(w.vm.form.stages.map((s) => [s.name, s.order])).toEqual([
			['New', 0],
			['Contacted', 1],
			['Won', 2],
		])
		expect(store.saveObject).not.toHaveBeenCalled()
		await w.vm.onSave()
		expect(store.saveObject).toHaveBeenCalledTimes(5)
		expect(
			store.saveObject.mock.calls.every(
				([type, p]) =>
					type === 'lead' && p.stage === 'Contacted' && p.stageOrder === 1,
			),
		).toBe(true)
		expect(w.emitted('save')[0][0].stages.map((s) => s.name)).toEqual([
			'New',
			'Contacted',
			'Won',
		])
	})

	it('keeps the stage when the user says so', async () => {
		rows['/apps/openregister/api/objects/r1/s-lead'] = [
			{ id: 'l1', stage: 'New' },
		]
		const w = await mountDialog({ pipeline })
		await w.vm.removeStage(0)
		expect(w.vm.removalWarning).toBe(
			'This stage has 1 item. It will be moved to the new first stage (Contacted).',
		)
		w.vm.pendingRemoval = null
		await w.vm.onSave()
		expect(store.saveObject).not.toHaveBeenCalled()
		expect(w.emitted('save')[0][0].stages).toHaveLength(4)
	})

	it('removes an empty stage at once, and a stage removed after its target takes the items further', async () => {
		rows['/apps/openregister/api/objects/r1/s-lead'] = [
			{ id: 'l1', stage: 'Qualified' },
			{ id: 'l2', stage: 'Contacted' },
		]
		const withReview = {
			...pipeline,
			stages: [
				...pipeline.stages.slice(0, 3),
				{ name: 'Review', order: 3 },
				{ name: 'Won', order: 4, isClosed: true, isWon: true },
			],
		}
		const w = await mountDialog({ pipeline: withReview })
		await w.vm.removeStage(0)
		expect(w.vm.pendingRemoval).toBe(null)
		expect(w.vm.form.stages.map((s) => s.name)).toEqual([
			'Contacted',
			'Qualified',
			'Review',
			'Won',
		])
		await w.vm.removeStage(1)
		w.vm.confirmRemoval()
		await w.vm.removeStage(0)
		expect(w.vm.removalWarning).toBe(
			'This stage has 1 item. It will be moved to the new first stage (Review).',
		)
		w.vm.confirmRemoval()
		await w.vm.onSave()
		expect(
			store.saveObject.mock.calls.map(([, p]) => [
				p.id,
				p.stage,
				p.stageOrder,
			]),
		).toEqual([
			['l1', 'Review', 0],
			['l2', 'Review', 0],
		])
	})

	it('does not save the pipeline when an item cannot be moved', async () => {
		rows['/apps/openregister/api/objects/r1/s-lead'] = [
			{ id: 'l1', stage: 'Qualified' },
		]
		store.saveObject.mockResolvedValueOnce(null)
		const w = await mountDialog({ pipeline })
		await w.vm.removeStage(2)
		w.vm.confirmRemoval()
		await w.vm.onSave()
		expect(w.emitted('save')).toBeUndefined()
		expect(w.vm.moveError).toBe(
			'The items of stage Qualified could not be moved; the pipeline is not saved.',
		)
	})
})
