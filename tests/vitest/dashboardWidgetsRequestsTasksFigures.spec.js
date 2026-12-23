import { flushPromises, mount } from '@vue/test-utils'
// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Nextcloud Dashboard widgets board PqDashboardWidgets adds: My requests
 * and Open tasks read My work's own source (GET /api/worklist/items, one lens,
 * by deadline) and say how each deadline stands; CRM figures shows clients,
 * open leads, pipeline value and conversion, a dash for what it cannot read.
 *
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-lists-my-requests-and-my-open-tasks
 * @spec openspec/changes/archive/2026-12-07-dashboard-widgets-requests-tasks-figures/specs/dashboard/spec.md#requirement-the-nextcloud-dashboard-shows-the-crm-figures-to-whoever-may-see-them
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { fold } from './support/foldSource.js'

const stores = vi.hoisted(() => ({ registry: {} }))
const analytics = vi.hoisted(() => ({ commercial: null, overview: null }))
const nav = vi.hoisted(() => ({ openRowTarget: null }))

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (m, k) => (vars && k in vars ? vars[k] : m)),
	translatePlural: (app, one, many, count, vars) =>
		(count === 1 ? one : many)
			.replace('%n', count)
			.replace(/{(\w+)}/g, (m, k) => (vars && k in vars ? vars[k] : m)),
}))
vi.mock('../../src/store/store.js', () => ({
	initializeStores: async () => ({
		objectStore: { objectTypeRegistry: stores.registry },
	}),
}))
vi.mock('../../src/services/localeUtils.js', () => ({
	formatMoney: (v) => `€ ${v}`,
	formatNumber: (v) => String(v),
	formatDate: (v) => `d:${v}`,
	getUserLocale: () => 'nl-NL',
}))
vi.mock('../../src/services/dashboardData.js', () => ({
	getCommercialOverview: vi.fn(async () => {
		if (analytics.commercial instanceof Error) throw analytics.commercial
		return analytics.commercial
	}),
	getAnalyticsOverview: vi.fn(async () => {
		if (analytics.overview instanceof Error) throw analytics.overview
		return analytics.overview
	}),
}))
vi.mock('@conduction/nextcloud-vue', () => {
	nav.openRowTarget = vi.fn()
	return {
		CnDataTable: {
			name: 'CnDataTable',
			props: ['rows', 'loading', 'emptyText'],
			emits: ['rowClick'],
			template: '<div class="table"><slot name="footer" /></div>',
		},
		openRowTarget: nav.openRowTarget,
	}
})

function t(app, text, vars) {
	return text.replace(/{(\w+)}/g, (m, k) => (vars && k in vars ? vars[k] : m))
}
function n(app, one, many, count, vars) {
	return t(app, (count === 1 ? one : many).replace('%n', count), vars)
}
globalThis.t = t
const mountOptions = { props: { title: 'W' }, global: { mocks: { t, n } } }
const ROOT = resolve(__dirname, '../..')

let widgets
let worklist

beforeAll(async () => {
	widgets = {
		requests: (await import('../../src/views/widgets/MyRequestsWidget.vue'))
			.default,
		tasks: (await import('../../src/views/widgets/OpenTasksWidget.vue')).default,
		figures: (await import('../../src/views/widgets/CrmFiguresWidget.vue'))
			.default,
	}
	worklist = await import('../../src/views/widgets/worklistWidget.js')
}, 60000)

let answers

beforeEach(() => {
	window.OC = { requestToken: 'tok' }
	stores.registry = {
		client: { register: 'r', schema: 'client' },
		lead: { register: 'r', schema: 'lead' },
	}
	analytics.commercial = null
	analytics.overview = null
	answers = {}
	vi.stubGlobal(
		'fetch',
		vi.fn(async (url) => {
			const key = Object.keys(answers).find((k) => url.includes(k))
			const answer = key ? answers[key] : { ok: true, body: {} }
			return { ok: answer.ok, json: async () => answer.body }
		}),
	)
})

afterEach(() => {
	vi.unstubAllGlobals()
	vi.restoreAllMocks()
})

const headers = {
	headers: {
		'Content-Type': 'application/json',
		requesttoken: 'tok',
		'OCS-APIREQUEST': 'true',
	},
}

describe('a request deadline in words', () => {
	// Wednesday 7 October 2026, 14:00.
	const now = new Date(2026, 9, 7, 14, 0)

	it('is overdue by days, due today, or days left', () => {
		expect(worklist.requestDueText('2026-10-05', now)).toBe('2 days overdue')
		expect(worklist.requestDueText('2026-10-06T09:00:00', now)).toBe(
			'1 day overdue',
		)
		expect(worklist.requestDueText('2026-10-07T09:00:00', now)).toBe('due today')
		expect(worklist.requestDueText('2026-10-08', now)).toBe('1 day left')
		expect(worklist.requestDueText('2026-10-10', now)).toBe('3 days left')
	})

	it('is empty without a readable deadline', () => {
		expect(worklist.requestDueText(null, now)).toBe('')
		expect(worklist.requestDueText('', now)).toBe('')
		expect(worklist.requestDueText('soon', now)).toBe('')
	})
})

describe('a task deadline in words', () => {
	const now = new Date(2026, 9, 7, 14, 0)

	it('is hours overdue within a day, days overdue after it', () => {
		expect(
			worklist.taskDueText(new Date(2026, 9, 7, 12, 30).toISOString(), now),
		).toBe('1 hour overdue')
		expect(
			worklist.taskDueText(new Date(2026, 9, 7, 13, 50).toISOString(), now),
		).toBe('1 hour overdue')
		expect(
			worklist.taskDueText(new Date(2026, 9, 7, 9, 0).toISOString(), now),
		).toBe('5 hours overdue')
		expect(
			worklist.taskDueText(new Date(2026, 9, 5, 9, 0).toISOString(), now),
		).toBe('2 days overdue')
	})

	it('switches to days at exactly a day late, rounds days down, and is not overdue at the deadline', () => {
		const day = (offset) => new Date(now.getTime() - offset).toISOString()
		expect(worklist.taskDueText(day(24 * 3600 * 1000), now)).toBe(
			'1 day overdue',
		)
		expect(worklist.taskDueText(day(24 * 3600 * 1000 - 1000), now)).toBe(
			'23 hours overdue',
		)
		expect(worklist.taskDueText(day(40 * 3600 * 1000), now)).toBe(
			'1 day overdue',
		)
		expect(worklist.taskDueText(day(0), now)).toMatch(/^today /)
	})

	it('names the time when it is due later today, the date when later', () => {
		const later = new Date(2026, 9, 7, 16, 0)
		expect(worklist.taskDueText(later.toISOString(), now)).toBe(
			'today '
				+ later.toLocaleTimeString('nl-NL', {
					hour: '2-digit',
					minute: '2-digit',
				}),
		)
		const next = new Date(2026, 9, 9, 10, 0).toISOString()
		expect(worklist.taskDueText(next, now)).toBe('d:' + next)
	})

	it('reads a whole-day deadline as due until the day ends', () => {
		expect(worklist.taskDueText('2026-10-07', now)).toBe('today')
		expect(worklist.taskDueText('2026-10-06', now)).toBe('1 day overdue')
		expect(worklist.taskDueText('2026-10-12', now)).toBe('d:2026-10-12')
		expect(worklist.taskDueText(undefined, now)).toBe('')
	})
})

describe('MyRequestsWidget', () => {
	it("reads My work's tickets by deadline and lists the requests with number, client and deadline", async () => {
		answers['worklist/items'] = {
			ok: true,
			body: {
				items: [
					{
						kind: 'request',
						id: 't1',
						title: 'Afvalpas kwijt',
						dueAt: null,
						clientName: 'Sanne de Vries',
						record: { reference: 'PQ-2026-0417' },
					},
					{ kind: 'complaint', id: 't2', title: 'Klacht', record: {} },
					{
						kind: 'request',
						id: 't3',
						title: 'Parkeervergunning',
						clientName: '',
						record: {
							reference: 'PQ-2026-0399',
							caseReference: 'ZAAK-1',
						},
					},
					{ kind: 'request', id: 't4', title: '', record: {} },
				],
			},
		}
		const wrapper = mount(widgets.requests, mountOptions)
		await flushPromises()

		expect(fetch.mock.calls).toEqual([
			[
				'/index.php/apps/pipelinq/api/worklist/items?lens=tickets&sort=deadline',
				headers,
			],
		])
		expect(wrapper.vm.items).toEqual([
			{
				id: 't1',
				mainText: 'Afvalpas kwijt',
				subText: 'PQ-2026-0417 · Sanne de Vries',
			},
			{
				id: 't3',
				mainText: 'Parkeervergunning',
				subText: 'PQ-2026-0399 · converted to a case · in dossiq',
			},
			{ id: 't4', mainText: 'Untitled request', subText: '' },
		])
		expect(wrapper.find('a').attributes('href')).toBe(
			'/index.php/apps/pipelinq/my-work',
		)
		expect(wrapper.vm.loading).toBe(false)
	})

	it('shows at most five rows and opens the clicked request', async () => {
		answers['worklist/items'] = {
			ok: true,
			body: {
				items: Array.from({ length: 8 }, (v, i) => ({
					kind: 'request',
					id: 'r' + i,
					title: 'R' + i,
					record: {},
				})),
			},
		}
		const wrapper = mount(widgets.requests, mountOptions)
		await flushPromises()
		expect(wrapper.vm.items).toHaveLength(5)

		const event = new MouseEvent('click')
		wrapper.vm.onShow({ id: 'r2' }, event)
		expect(nav.openRowTarget).toHaveBeenCalledWith(
			event,
			'/index.php/apps/pipelinq/tickets/r2',
		)
	})

	it('logs a refused read and lists nothing', async () => {
		const error = vi.spyOn(console, 'error').mockImplementation(() => {})
		answers['worklist/items'] = { ok: false, body: {} }
		const wrapper = mount(widgets.requests, mountOptions)
		await flushPromises()
		expect(error).toHaveBeenCalledWith(
			'MyRequestsWidget fetch error:',
			new Error('Failed to fetch worklist'),
		)
		expect(wrapper.vm.items).toEqual([])
		expect(wrapper.vm.loading).toBe(false)
	})
})

describe('OpenTasksWidget', () => {
	it("reads My work's tasks by deadline and leaves out tasks without one", async () => {
		answers['worklist/items'] = {
			ok: true,
			body: {
				items: [
					{
						kind: 'task',
						id: 'k1',
						title: 'Terugbellen M. de Graaf',
						dueAt: '2000-01-01',
						record: {},
					},
					{
						kind: 'task',
						id: 'k2',
						title: 'Zonder deadline',
						dueAt: null,
						record: {},
					},
					{
						kind: 'task',
						id: 'k3',
						title: '',
						dueAt: '2999-01-01',
						record: {},
					},
				],
			},
		}
		const wrapper = mount(widgets.tasks, mountOptions)
		await flushPromises()

		expect(fetch.mock.calls).toEqual([
			[
				'/index.php/apps/pipelinq/api/worklist/items?lens=tasks&sort=deadline',
				headers,
			],
		])
		expect(wrapper.vm.items.map((row) => row.id)).toEqual(['k1', 'k3'])
		expect(wrapper.vm.items[0].mainText).toBe('Terugbellen M. de Graaf')
		expect(wrapper.vm.items[0].subText).toMatch(/days overdue$/)
		expect(wrapper.vm.items[1]).toEqual({
			id: 'k3',
			mainText: 'Untitled task',
			subText: 'd:2999-01-01',
		})
		expect(wrapper.find('a').attributes('href')).toBe(
			'/index.php/apps/pipelinq/tasks',
		)

		const event = new MouseEvent('click')
		wrapper.vm.onShow({ id: 'k1' }, event)
		expect(nav.openRowTarget).toHaveBeenCalledWith(
			event,
			'/index.php/apps/pipelinq/tasks/k1',
		)
	})

	it('reads a body without items as none, and logs a failed read', async () => {
		answers['worklist/items'] = { ok: true, body: {} }
		const empty = mount(widgets.tasks, mountOptions)
		await flushPromises()
		expect(empty.vm.items).toEqual([])

		const error = vi.spyOn(console, 'error').mockImplementation(() => {})
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => {
				throw new Error('offline')
			}),
		)
		mount(widgets.tasks, mountOptions)
		await flushPromises()
		expect(error).toHaveBeenCalledWith(
			'OpenTasksWidget fetch error:',
			new Error('offline'),
		)
	})
})

describe('CrmFiguresWidget', () => {
	it('shows clients, open leads, pipeline value and conversion with their notes', async () => {
		vi.useFakeTimers({ toFake: ['Date'] })
		vi.setSystemTime(new Date(2026, 9, 7, 14, 0))
		answers['r/client?_limit=1&%40self'] = { ok: true, body: { total: 18 } }
		answers['r/client?_limit=1'] = { ok: true, body: { total: 412 } }
		answers['r/lead?_limit=1'] = { ok: true, body: { total: 4 } }
		analytics.commercial = {
			openCount: 11,
			openPipelineValue: 286000,
			weightedForecast: 142900,
		}
		analytics.overview = {
			leadConversionRate: 27.6,
			previousPeriod: { leadConversionRate: 23.4 },
		}

		const wrapper = mount(widgets.figures, mountOptions)
		await flushPromises()
		vi.useRealTimers()

		const urls = fetch.mock.calls.map(([url]) => decodeURIComponent(url))
		expect(urls).toEqual([
			'/index.php/apps/openregister/api/objects/r/client?_limit=1',
			'/index.php/apps/openregister/api/objects/r/client?_limit=1&@self[created][gte]=2026-10-01',
			'/index.php/apps/openregister/api/objects/r/lead?_limit=1&@self[created][gte]=2026-10-05',
		])
		expect(wrapper.vm.figures).toEqual([
			{
				id: 'clients',
				label: 'Clients',
				value: '412',
				note: '+18 this month',
			},
			{
				id: 'open-leads',
				label: 'Open leads',
				value: '11',
				note: '4 new this week',
			},
			{
				id: 'pipeline-value',
				label: 'Pipeline value',
				value: '€ 286000',
				note: 'weighted € 142900',
			},
			{
				id: 'conversion',
				label: 'Conversion',
				value: '28%',
				note: 'quarter, +4 points',
			},
		])
		expect(wrapper.findAll('[data-testid^="crm-figure-"]')).toHaveLength(4)
		expect(wrapper.find('a').attributes('href')).toBe(
			'/index.php/apps/pipelinq/',
		)
	})

	it('shows a dash for every figure it cannot read, never a zero', async () => {
		stores.registry = {}
		analytics.commercial = new Error('403')
		analytics.overview = new Error('403')
		const wrapper = mount(widgets.figures, mountOptions)
		await flushPromises()

		expect(fetch).not.toHaveBeenCalled()
		expect(wrapper.vm.figures.map((f) => [f.value, f.note])).toEqual([
			['–', ''],
			['–', ''],
			['–', ''],
			['–', ''],
		])
	})

	it('says the quarter without a comparison, and a fall as negative points', async () => {
		answers['r/client'] = { ok: false, body: {} }
		answers['r/lead'] = { ok: true, body: { total: 'many' } }
		analytics.overview = { leadConversionRate: 30, previousPeriod: {} }
		const first = mount(widgets.figures, mountOptions)
		await flushPromises()
		expect(first.vm.figures[0].value).toBe('–')
		expect(first.vm.figures[1].note).toBe('')
		expect(first.vm.figures[3].note).toBe('this quarter')

		analytics.overview = {
			leadConversionRate: 20,
			previousPeriod: { leadConversionRate: 21 },
		}
		const second = mount(widgets.figures, mountOptions)
		await flushPromises()
		expect(second.vm.figures[3].note).toBe('quarter, -1 point')
	})

	it('gives the week from Monday and the month from its first day', async () => {
		const { weekStart, monthStart } =
			await import('../../src/views/widgets/CrmFiguresWidget.vue')
		expect(weekStart(new Date(2026, 9, 11, 9))).toBe('2026-10-05')
		expect(weekStart(new Date(2026, 9, 5, 9))).toBe('2026-10-05')
		expect(monthStart(new Date(2026, 9, 31))).toBe('2026-10-01')
	})
})

describe('the three widget entries', () => {
	it.each([
		['myRequestsWidget', 'MyRequestsWidget', 'pipelinq_my_requests_widget'],
		['openTasksWidget', 'OpenTasksWidget', 'pipelinq_open_tasks_widget'],
		['crmFiguresWidget', 'CrmFiguresWidget', 'pipelinq_crm_figures_widget'],
	])(
		'%s registers %s under the id its PHP class declares',
		(entry, component, id) => {
			const source = readFileSync(resolve(ROOT, `src/${entry}.js`), 'utf8')
			expect(fold(source)).toContain(`registerDashboardWidget('${id}'`)
			expect(source).toContain(`./views/widgets/${component}.vue`)
			const php = readFileSync(
				resolve(ROOT, `lib/Dashboard/${component}.php`),
				'utf8',
			)
			expect(php).toContain(`return '${id}';`)
		},
	)
})
