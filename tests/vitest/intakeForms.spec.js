/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Intake forms list of board PqIntakeFormulier: one row per website form
 * with its name, where its questions live, what a submit becomes, its key and
 * its status, under the settings next to Website submissions.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (orig) => ({
	...(await orig()),
	translate: (app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (match, name) => (name in vars ? vars[name] : match)),
}))

const { webFormDestination, webFormSource } = await import('../../src/services/webFormFormatters.js')
const { CELL_FORMATTERS } = await import('../../src/services/cellFormatters.js')

const root = resolve(__dirname, '../..')
const read = (...parts) => JSON.parse(readFileSync(resolve(root, ...parts), 'utf8'))
const fragment = read('src', 'manifest.d', '26-intake-forms.json')
const schema = read('lib', 'Settings', 'register.d', '26-web-form.json').components.schemas.webForm
const nl = read('l10n', 'nl.json').translations

describe('the Intake forms list', () => {
	const page = fragment.pages.find((entry) => entry.id === 'IntakeForms')

	it('lists the website forms by name with the board\'s five columns', () => {
		expect(page).toMatchObject({ type: 'index', route: '/intake-forms', title: 'Intake forms' })
		expect(page.config).toMatchObject({ register: 'pipelinq', schema: 'webForm', sortKey: 'title', sortOrder: 'asc' })
		expect(page.config.columns.map((column) => column.key)).toEqual(['title', 'formsFormId', 'destination', 'key', 'status'])
		for (const column of page.config.columns) {
			expect(Object.keys(schema.properties)).toContain(column.key)
		}
	})

	it('names every column formatter it uses, and badges the status with its label', () => {
		for (const column of page.config.columns.filter((entry) => entry.formatter)) {
			expect(typeof CELL_FORMATTERS[column.formatter], column.formatter).toBe('function')
		}
		const status = page.config.columns.find((column) => column.key === 'status')
		expect(status).toMatchObject({ widget: 'badge', formatter: 'enumLabel' })
		expect(Object.keys(status.widgetProps.colorMap).sort()).toEqual([...schema.properties.status.enum].sort())
	})

	it('offers no builder: no add, edit, copy or delete on the list', () => {
		for (const flag of ['showAdd', 'showEditAction', 'showCopyAction', 'showDeleteAction', 'showMassDelete']) {
			expect(page.config[flag], flag).toBe(false)
		}
	})

	it('sits in the settings next to Website submissions in both menu profiles', () => {
		expect(fragment.menu).toEqual([expect.objectContaining({ id: 'IntakeForms', route: 'IntakeForms', label: 'Intake forms' })])
		for (const file of ['menu-layout.json', 'menu-layout.simple.json']) {
			const section = read('src', file).settingsSection
			expect(section.indexOf('IntakeForms'), file).toBe(section.indexOf('WebsiteSubmissions') + 1)
		}
	})

	it('has every visible string in Dutch', () => {
		const strings = [page.title, fragment.menu[0].label, ...page.config.columns.map((column) => column.label)]
		for (const text of strings) {
			expect(nl[text], text).toBeTruthy()
		}
		expect(nl[page.config.countText]).toBeTruthy()
	})
})

describe('where the questions live', () => {
	it('is Nextcloud Forms for a form bound to one, else pipelinq\'s public form', () => {
		expect(webFormSource(12)).toBe('Nextcloud Forms')
		expect(webFormSource(null)).toBe('pipelinq\'s public form')
		expect(webFormSource(undefined)).toBe('pipelinq\'s public form')
	})
})

describe('what a submit becomes', () => {
	it('names a fixed ticket type, the category and the channel', () => {
		const row = { destination: { register: 'pipelinq', schema: 'ticket' }, mapping: { fixed: { ticketType: 'melding', category: 'Public space', channel: 'website' } } }
		expect(webFormDestination(row.destination, row)).toBe('Report, category Public space, channel website')
	})

	it('reads a ticket without a type as a request, and a lead as a lead', () => {
		expect(webFormDestination({ schema: 'ticket' }, { mapping: { fixed: { channel: 'website' } } })).toBe('Request, channel website')
		expect(webFormDestination({ schema: 'lead' }, {})).toBe('Lead')
		expect(webFormDestination({ schema: 'survey' }, {})).toBe('survey')
	})

	it('names each object a form writes at once', () => {
		const row = { writes: [{ as: 'contact', schema: 'contact', mapping: {} }, { as: 'lead', schema: 'lead', mapping: { fixed: { channel: 'web' } } }] }
		expect(webFormDestination(undefined, row)).toBe('Contact + Lead, channel web')
	})

	it('is empty for a form that names no destination', () => {
		expect(webFormDestination(undefined, {})).toBe('')
		expect(webFormDestination({ register: 'pipelinq' }, { writes: [] })).toBe('')
	})
})
