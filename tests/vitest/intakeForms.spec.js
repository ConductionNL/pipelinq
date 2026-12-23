/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Intake forms list of board PqIntakeForm: one row per website form
 * with its name, where its questions live, what a submit becomes, its key and
 * its status, under the settings next to Website submissions.
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-3.5
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, name) =>
			name in vars ? vars[name] : match,
		),
}))

const { webFormDestination, webFormSource, webFormStatus, webFormSubmissions } =
	await import('../../src/services/webFormFormatters.js')
const {
	loadWebFormOverview,
	resetWebFormOverview,
	webFormOverviewFor,
	webFormOverviewState,
	MAX_AGE_MS,
} = await import('../../src/services/webFormOverview.js')
const { CELL_FORMATTERS } = await import('../../src/services/cellFormatters.js')

const root = resolve(__dirname, '../..')
const read = (...parts) => JSON.parse(readFileSync(resolve(root, ...parts), 'utf8'))
const fragment = read('src', 'manifest.d', '26-intake-forms.json')
const schema = read('lib', 'Settings', 'register.d', '26-web-form.json').components
	.schemas.webForm
const nl = read('l10n', 'source', 'nl.json').translations

describe('the Intake forms list', () => {
	const page = fragment.pages.find((entry) => entry.id === 'IntakeForms')

	it("lists the website forms by name with the board's six columns", () => {
		expect(page).toMatchObject({
			type: 'index',
			route: '/intake-forms',
			title: 'Intake forms',
		})
		expect(page.config).toMatchObject({
			register: 'pipelinq',
			schema: 'webForm',
			sortKey: 'title',
			sortOrder: 'asc',
		})
		expect(page.config.columns.map((column) => column.key)).toEqual([
			'title',
			'formsFormId',
			'destination',
			'key',
			'status',
			'id',
		])
		for (const column of page.config.columns.filter(
			(entry) => entry.key !== 'id',
		)) {
			expect(Object.keys(schema.properties)).toContain(column.key)
		}
		expect(page.config.columns.at(-1)).toMatchObject({
			key: 'id',
			label: 'Submissions',
			formatter: 'webFormSubmissions',
			sortable: false,
		})
	})

	it('names every column formatter it uses, and badges the status with its label', () => {
		for (const column of page.config.columns.filter(
			(entry) => entry.formatter,
		)) {
			expect(typeof CELL_FORMATTERS[column.formatter], column.formatter).toBe(
				'function',
			)
		}
		const status = page.config.columns.find((column) => column.key === 'status')
		expect(status).toMatchObject({ widget: 'badge', formatter: 'webFormStatus' })
		expect(Object.keys(status.widgetProps.colorMap).sort()).toEqual(
			[...schema.properties.status.enum].sort(),
		)
	})

	it('offers no builder: no add, edit, copy or delete on the list', () => {
		for (const flag of [
			'showAdd',
			'showEditAction',
			'showCopyAction',
			'showDeleteAction',
			'showMassDelete',
		]) {
			expect(page.config[flag], flag).toBe(false)
		}
	})

	it('sits in the settings next to Website submissions in both menu profiles', () => {
		expect(fragment.menu).toEqual([
			expect.objectContaining({
				id: 'IntakeForms',
				route: 'IntakeForms',
				label: 'Intake forms',
			}),
		])
		for (const file of ['menu-layout.json', 'menu-layout.simple.json']) {
			const section = read('src', file).settingsSection
			expect(section.indexOf('IntakeForms'), file).toBe(
				section.indexOf('WebsiteSubmissions') + 1,
			)
		}
	})

	it('has every visible string in Dutch', () => {
		const strings = [
			page.title,
			fragment.menu[0].label,
			...page.config.columns.map((column) => column.label),
		]
		for (const text of strings) {
			expect(nl[text], text).toBeTruthy()
		}
		expect(nl[page.config.countText]).toBeTruthy()
	})
})

describe('where the questions live', () => {
	it('is Nextcloud Forms for a form bound to one, else An external website', () => {
		expect(webFormSource(12)).toBe('Nextcloud Forms')
		expect(webFormSource(null)).toBe('An external website')
		expect(webFormSource(undefined)).toBe('An external website')
	})
})

describe('what a submit becomes', () => {
	it('names a fixed ticket type, the category and the channel', () => {
		const row = {
			destination: { register: 'pipelinq', schema: 'ticket' },
			mapping: {
				fixed: {
					ticketType: 'melding',
					category: 'Public space',
					channel: 'website',
				},
			},
		}
		expect(webFormDestination(row.destination, row)).toBe(
			'Report, category Public space, channel website',
		)
	})

	it('reads a ticket without a type as a request, and a lead as a lead', () => {
		expect(
			webFormDestination(
				{ schema: 'ticket' },
				{ mapping: { fixed: { channel: 'website' } } },
			),
		).toBe('Request, channel website')
		expect(webFormDestination({ schema: 'lead' }, {})).toBe('Lead')
		expect(webFormDestination({ schema: 'survey' }, {})).toBe('survey')
	})

	it('uses a single write, skips empty writes and falls back to the destination', () => {
		expect(
			webFormDestination(
				{ schema: 'survey' },
				{ writes: [{ schema: 'lead', mapping: {} }] },
			),
		).toBe('Lead')
		expect(
			webFormDestination(
				{ schema: 'lead' },
				{ writes: [null, { as: 'x', mapping: {} }, { schema: 'contact' }] },
			),
		).toBe('Contact')
		expect(webFormDestination({ schema: 'lead' }, { writes: [] })).toBe('Lead')
		expect(webFormDestination(undefined, { writes: [{ as: 'x' }] })).toBe('')
	})

	it('reads the ticket type from each write before the shared fixed values', () => {
		const row = {
			mapping: { fixed: { ticketType: 'melding' } },
			writes: [
				{ schema: 'ticket', mapping: { fixed: { ticketType: 'melding' } } },
				{ schema: 'ticket', mapping: { fixed: {} } },
			],
		}
		expect(webFormDestination(undefined, row)).toBe('Report + Request')
	})

	it('names each object a form writes at once', () => {
		const row = {
			writes: [
				{ as: 'contact', schema: 'contact', mapping: {} },
				{
					as: 'lead',
					schema: 'lead',
					mapping: { fixed: { channel: 'web' } },
				},
			],
		}
		expect(webFormDestination(undefined, row)).toBe(
			'Contact + Lead, channel web',
		)
	})

	it('is empty for a form that names no destination', () => {
		expect(webFormDestination(undefined, {})).toBe('')
		expect(webFormDestination({ register: 'pipelinq' }, { writes: [] })).toBe('')
	})
})

describe('submits this month and the check (board PqIntakeForm)', () => {
	const melding = { id: 'f-melding', status: 'published' }
	const afspraak = { id: 'f-afspraak', status: 'published' }
	const contact = { id: 'f-contact', status: 'draft' }

	beforeEach(() => resetWebFormOverview())

	it('shows each published form\'s submits this month, and "Published, needs a check" for a form that would be refused now', async () => {
		await loadWebFormOverview(async () => ({
			'f-melding': {
				submissionsThisMonth: 41,
				needsCheck: true,
				findings: [{ code: 'question-unknown' }],
			},
			'f-afspraak': {
				submissionsThisMonth: 126,
				needsCheck: false,
				findings: [],
			},
		}))

		expect(webFormSubmissions('f-melding', melding)).toBe('41 this month')
		expect(webFormSubmissions('f-afspraak', afspraak)).toBe('126 this month')
		expect(webFormStatus('published', melding)).toBe('Published, needs a check')
		expect(webFormStatus('published', afspraak)).toBe('Published')
	})

	it('says a draft is not yet published and an unpublished form is not published, without a count', async () => {
		await loadWebFormOverview(async () => ({}))

		expect(webFormSubmissions('f-contact', contact)).toBe('not yet published')
		expect(
			webFormSubmissions('f-old', { id: 'f-old', status: 'unpublished' }),
		).toBe('not published')
		expect(webFormStatus('draft', contact)).toBe('Draft')
		expect(webFormStatus('unpublished', { id: 'f-old' })).toBe('Unpublished')
		expect(webFormStatus('archived', {})).toBe('archived')
	})

	it('shows an ellipsis while the count is read, and a failed read keeps the plain status', async () => {
		await loadWebFormOverview(async () => {
			throw new Error('503')
		})

		expect(webFormOverviewState.failed).toBe(true)
		expect(webFormSubmissions('f-melding', melding)).toBe('…')
		expect(webFormStatus('published', melding)).toBe('Published')
	})

	it('reads the overview once for every row, and again only after a minute', async () => {
		const fetcher = vi.fn(async () => ({
			'f-melding': { submissionsThisMonth: 3, needsCheck: false },
		}))
		const now = 1_000_000
		await Promise.all([
			loadWebFormOverview(fetcher, now),
			loadWebFormOverview(fetcher, now),
		])
		expect(fetcher).toHaveBeenCalledTimes(1)

		expect(webFormOverviewFor('f-melding', now + 1000)).toEqual({
			submissionsThisMonth: 3,
			needsCheck: false,
		})
		expect(webFormOverviewFor('f-unknown', now + 1000)).toBeNull()
		await Promise.resolve()
		expect(fetcher).toHaveBeenCalledTimes(1)
		expect(MAX_AGE_MS).toBe(60_000)
	})

	it('has its strings in Dutch', () => {
		for (const text of [
			'Submissions',
			'Published, needs a check',
			'not yet published',
			'not published',
			'{count} this month',
		]) {
			expect(nl[text], text).toBeTruthy()
		}
	})
})
