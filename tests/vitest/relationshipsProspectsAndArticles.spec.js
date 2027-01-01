// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contact relationships (grouping, the search, duplicates, saving both ends
 * and removing them), the prospect list (lenses, sorting, paging, the header
 * line and adding a prospect as a client), each run against a plain component
 * context.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.n = (app, one, many, count, vars = {}) =>
		globalThis.t(app, count === 1 ? one : many, vars)
})

const stub = (name) => ({ name, render: () => null })
const toasts = []
const http = vi.hoisted(() => ({ get: vi.fn() }))
const bus = vi.hoisted(() => ({ emitted: [], subscribed: [], unsubscribed: [] }))
vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/event-bus', () => ({
	emit: (name, payload) => bus.emitted.push([name, payload]),
	subscribe: (name) => bus.subscribed.push(name),
	unsubscribe: (name) => bus.unsubscribed.push(name),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: (m) => toasts.push(['error', m]),
	showSuccess: (m) => toasts.push(['success', m]),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('NcButton'),
	NcEmptyContent: stub('NcEmptyContent'),
	NcLoadingIcon: stub('NcLoadingIcon'),
	NcNoteCard: stub('NcNoteCard'),
	NcSelect: stub('NcSelect'),
	NcTextField: stub('NcTextField'),
}))
const openRowTarget = vi.fn()
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDetailCard: stub('CnDetailCard'),
	CnIndexPage: stub('CnIndexPage'),
	CnQuickFilterBar: stub('CnQuickFilterBar'),
	cnRenderMarkdown: (text) => `<p>${text}</p>`,
	openRowTarget: (...args) => openRowTarget(...args),
	resolveImageUrl: (path) => `/resolved/${path}`,
}))
vi.mock('../../src/dialogs/RemoveRelationshipDialog.vue', () => ({
	default: stub('RemoveRelationshipDialog'),
}))
const objectStore = {
	fetchCollection: vi.fn(),
	fetchObject: vi.fn(),
	saveObject: vi.fn(),
	deleteObject: vi.fn(),
}
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore,
}))
// No relationship types configured: the shipped ones (relationship-types-admin).
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({ config: null }),
}))
const prospectStore = {
	prospects: [],
	icp: null,
	error: '',
	cachedAt: null,
	fetchProspects: vi.fn(),
	removeProspect: vi.fn(),
}
vi.mock('../../src/store/modules/prospect.js', () => ({
	useProspectStore: () => prospectStore,
}))
vi.mock('../../src/services/contactSyncApi.js', () => ({
	createWithContact: vi.fn(),
}))

const { default: ContactRelationships } =
	await import('../../src/components/ContactRelationships.vue')
const { createWithContact } = await import('../../src/services/contactSyncApi.js')

/**
 * A component context: data, props and extras, computed values as getters
 * and methods bound.
 *
 * @param {object} comp The component definition.
 * @param {object} [props] Its props.
 * @param {object} [extra] Anything else on `this`.
 * @return {object} The context.
 */
function context(comp, props = {}, extra = {}) {
	const ctx = { $emit: vi.fn(), t: globalThis.t, ...props, ...extra }
	Object.assign(ctx, comp.data ? comp.data.call(ctx) : {})
	for (const [name, def] of Object.entries(comp.computed || {})) {
		Object.defineProperty(ctx, name, {
			get: () => def.call(ctx),
			configurable: true,
		})
	}
	for (const [name, fn] of Object.entries(comp.methods || {})) {
		ctx[name] = fn.bind(ctx)
	}
	return ctx
}

beforeEach(() => {
	toasts.length = 0
	bus.emitted.length = 0
	bus.subscribed.length = 0
	bus.unsubscribed.length = 0
	vi.clearAllMocks()
	for (const fn of [...Object.values(objectStore), http.get, createWithContact]) {
		fn.mockReset()
	}
	vi.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	vi.restoreAllMocks()
	vi.useRealTimers()
})

describe('ContactRelationships', () => {
	const rel = (over) => ({
		id: 'r1',
		fromContact: 'me',
		toContact: 'p1',
		type: 'partner',
		category: 'Familie',
		...over,
	})

	it('loads the relationships and names the other end of each', async () => {
		objectStore.fetchCollection.mockResolvedValueOnce([
			rel(),
			rel({ id: 'r2', toContact: 'c1', toType: 'client' }),
			rel({ id: 'r3' }),
		])
		objectStore.fetchObject.mockImplementation(async (type, id) =>
			id === 'p1' ? { name: 'Piet' } : null,
		)
		const c = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		await ContactRelationships.mounted.call(c)
		await new Promise((resolve) => setTimeout(resolve, 0))
		expect(objectStore.fetchCollection).toHaveBeenCalledWith('relationship', {
			_limit: 100,
			fromContact: 'me',
		})
		expect(objectStore.fetchObject.mock.calls.slice(0, 2)).toEqual([
			['contact', 'p1'],
			['client', 'c1'],
		])
		expect([
			c.getEntityName('p1'),
			c.getEntityName('c1'),
			c.getEntityName('zz'),
			c.getEntityName(''),
		]).toEqual(['Piet', '[Deleted]', 'zz', '-'])
		objectStore.fetchCollection.mockRejectedValueOnce(new Error('x'))
		await c.fetchRelationships()
		expect([c.relationships, c.loading]).toEqual([[], false])
	})

	it('groups by category in the order that suits a person or an organisation', () => {
		const relationships = [
			rel({ category: 'Organisatie' }),
			rel({ category: 'Familie' }),
			rel({ category: undefined }),
			rel({ category: 'Professioneel' }),
		]
		const person = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		person.relationships = relationships
		expect(person.groupedRelationships.map((g) => g.category)).toEqual([
			'Familie',
			'Professioneel',
			'Organisatie',
			'Other',
		])
		const org = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'client',
		})
		org.relationships = relationships
		expect(org.groupedRelationships.map((g) => g.category)).toEqual([
			'Organisatie',
			'Professioneel',
			'Familie',
			'Other',
		])
		expect(person.typeOptions[1]).toEqual({
			value: 'ouder',
			label: 'Ouder (Familie)',
			inverse: 'kind',
			category: 'Familie',
			symmetric: false,
		})
		expect(person.strengthOptions.map((o) => o.value)).toEqual([
			'strong',
			'medium',
			'weak',
		])
	})

	it('tells an ended relationship and opens the other end', () => {
		vi.useFakeTimers({ now: new Date('2026-05-15T12:00:00Z'), toFake: ['Date'] })
		const c = context(
			ContactRelationships,
			{ entityId: 'me', entityType: 'contact' },
			{ $router: 'router' },
		)
		expect([
			c.isEnded({}),
			c.isEnded({ endDate: '2026-05-01' }),
			c.isEnded({ endDate: '2026-06-01' }),
		]).toEqual([false, true, false])
		c.navigateToEntity({ toType: 'client', toContact: 'c1' }, 'event')
		c.navigateToEntity({ toContact: 'p1' }, 'event')
		expect(openRowTarget.mock.calls.map((call) => call[1])).toEqual([
			{ name: 'ClientDetail', params: { id: 'c1' } },
			{ name: 'ContactDetail', params: { id: 'p1' } },
		])
		expect(openRowTarget.mock.calls[0][2]).toBe('router')
		c.onTypeSelect('werkgever')
		expect([
			c.addForm._inverse,
			c.addForm._category,
			c.addForm._symmetric,
		]).toEqual(['werknemer', 'Professioneel', false])
		c.onTypeSelect('unknown')
		expect(c.addForm._inverse).toBe('werknemer')
	})

	it('searches contacts and clients after a pause, leaving out itself', async () => {
		vi.useFakeTimers()
		objectStore.fetchCollection.mockImplementation(async (type) =>
			type === 'contact'
				? [
						{ id: 'me', name: 'Me' },
						{ id: 'p1', name: 'Piet' },
					]
				: [{ id: 'c1', name: 'Acme' }],
		)
		const c = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		await c.searchEntities('p')
		expect(c.entityOptions).toEqual([])
		await c.searchEntities('pi')
		await c.searchEntities('pie')
		await vi.advanceTimersByTimeAsync(300)
		expect(objectStore.fetchCollection).toHaveBeenCalledTimes(2)
		expect(objectStore.fetchCollection.mock.calls[0]).toEqual([
			'contact',
			{ _search: 'pie', _limit: 10 },
		])
		expect(c.entityOptions).toEqual([
			{ id: 'p1', name: 'Piet (contact)', entityType: 'contact' },
			{ id: 'c1', name: 'Acme (client)', entityType: 'client' },
		])
		objectStore.fetchCollection.mockRejectedValue(new Error('x'))
		await c.searchEntities('zz')
		await vi.advanceTimersByTimeAsync(300)
		expect(c.entityOptions).toEqual([])
	})

	it('saves both ends of a new relationship, refusing a duplicate', async () => {
		const c = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		await c.saveRelationship()
		expect(objectStore.saveObject).not.toHaveBeenCalled()
		c.relationships = [rel()]
		c.addForm = { ...c.addForm, toContact: 'p1', type: 'partner' }
		await c.saveRelationship()
		expect(toasts).toEqual([['error', 'This relationship already exists']])
		c.entityOptions = [{ id: 'c1', entityType: 'client' }]
		c.addForm = {
			...c.addForm,
			toContact: 'c1',
			type: 'werknemer',
			endDate: '2026-12-31',
		}
		objectStore.fetchCollection.mockResolvedValue([])
		await c.saveRelationship()
		expect(objectStore.saveObject.mock.calls.map((call) => call[1])).toEqual([
			{
				fromContact: 'me',
				toContact: 'c1',
				fromType: 'contact',
				toType: 'client',
				type: 'werknemer',
				inverseType: 'werkgever',
				category: 'Professioneel',
				notes: '',
				startDate: null,
				endDate: '2026-12-31',
				strength: 'medium',
			},
			{
				fromContact: 'c1',
				toContact: 'me',
				fromType: 'client',
				toType: 'contact',
				type: 'werkgever',
				inverseType: 'werknemer',
				category: 'Professioneel',
				notes: '',
				startDate: null,
				endDate: '2026-12-31',
				strength: 'medium',
			},
		])
		expect([toasts.at(-1), c.showAddDialog, c.addForm.toContact]).toEqual([
			['success', 'Relationship saved'],
			false,
			null,
		])
	})

	it('edits a relationship together with its inverse, and reports a failed save', async () => {
		const c = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		c.relationships = [
			rel({ notes: 'n', strength: 'strong' }),
			{ id: 'inv', fromContact: 'p1', toContact: 'me' },
		]
		c.editRelationship(c.relationships[0])
		expect([
			c.showAddDialog,
			c.editingRelationship._inverseId,
			c.addForm,
		]).toEqual([
			true,
			'inv',
			{
				toContact: 'p1',
				type: 'partner',
				notes: 'n',
				startDate: '',
				endDate: '',
				strength: 'strong',
			},
		])
		expect(c.isDuplicateRelationship()).toBe(false)
		objectStore.fetchCollection.mockResolvedValue([])
		await c.saveRelationship()
		expect(
			objectStore.saveObject.mock.calls.map((call) => [
				call[1].id,
				call[1].type,
			]),
		).toEqual([
			['r1', 'partner'],
			['inv', 'partner'],
		])
		c.editRelationship(rel({ toContact: 'lonely' }))
		expect(c.editingRelationship._inverseId).toBeUndefined()
		expect(c.selectedEntityType()).toBe('contact')
		objectStore.saveObject.mockRejectedValueOnce(new Error('Not allowed'))
		await c.saveRelationship()
		objectStore.saveObject.mockRejectedValueOnce({})
		await c.saveRelationship()
		expect(toasts.slice(-2)).toEqual([
			['error', 'Not allowed'],
			['error', 'Failed to save relationship'],
		])
	})

	it('removes a relationship and every inverse of it', async () => {
		const c = context(ContactRelationships, {
			entityId: 'me',
			entityType: 'contact',
		})
		await c.confirmRemove()
		expect(objectStore.deleteObject).not.toHaveBeenCalled()
		c.removeRelationship(rel())
		expect(c.showDeleteDialog).toBe(true)
		objectStore.fetchCollection
			.mockResolvedValueOnce([{ id: 'inv1' }, { id: 'inv2' }])
			.mockResolvedValue([])
		await c.confirmRemove()
		expect(objectStore.fetchCollection.mock.calls[0]).toEqual([
			'relationship',
			{ _limit: 10, fromContact: 'p1', toContact: 'me' },
		])
		expect(objectStore.deleteObject.mock.calls.map((call) => call[1])).toEqual([
			'r1',
			'inv1',
			'inv2',
		])
		expect([c.showDeleteDialog, c.deletingRelationship, toasts]).toEqual([
			false,
			null,
			[['success', 'Relationship removed']],
		])
		c.removeRelationship(rel())
		objectStore.deleteObject.mockRejectedValueOnce({})
		await c.confirmRemove()
		expect(toasts.at(-1)).toEqual(['error', 'Failed to remove relationship'])
	})
})

