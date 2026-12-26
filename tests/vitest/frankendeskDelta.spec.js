/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The frankendesk example set's manifest_delta, merged over the simple
 * profile's menu, gives the navigation of board frankendesk/Sidebar.
 *
 * @spec openspec/changes/frankendesk-navigation/specs/example-data/spec.md
 * @spec openspec/changes/frankendesk-organisation-page/specs/example-data/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', async () => {
	const { mergeManifestDelta } =
		await import('@conduction/nextcloud-vue/src/utils/mergeManifestDelta.js')
	return { mergeManifestDelta }
})

const { applyInstanceDelta } = await import('../../src/services/instanceDelta.js')
const simple = (await import('../../src/menu-layout.simple.json')).default
const set = (await import('../../lib/Settings/example-sets/frankendesk.json'))
	.default
const bundled = (await import('../../src/manifest.json')).default

/**
 * @return {object} The set's delta.
 */
function delta() {
	return JSON.parse(
		set.appConfig.find((entry) => entry.key === 'manifest_delta').value,
	)
}

describe('frankendesk navigation', () => {
	it('shows the board menu in the board order', () => {
		const merged = applyInstanceDelta(
			{
				menu: simple.menu,
				nav: simple.nav,
				pages: [{ id: 'Clients', title: 'Clients' }],
			},
			delta(),
		)
		const labels = merged.menu
			.filter((item) => item.section !== 'footer')
			.sort((a, b) => a.order - b.order)
			.map((item) => item.label)
		expect(labels).toEqual([
			'Dashboard',
			'Mijn opvolging',
			'Opvolging team',
			'Relaties',
			'Organisaties',
			'Personen',
			'Contactmomenten',
			'Trajecten',
			'Onboardings',
			'Verlengingen',
		])
		const byId = Object.fromEntries(merged.menu.map((item) => [item.id, item]))
		expect(byId.MyWork.label).toBe('Mijn opvolging')
		expect(byId.Queue.label).toBe('Opvolging team')
		expect(byId.RenewalsMenu.query).toEqual({ status: 'expiring' })
		expect(merged.nav.primaryAction.label).toBe('Nieuw contactmoment')
		expect(merged.nav.primaryAction.action.target).toBe('RequestCreateDialog')
		expect(merged.pages[0].title).toBe('Relaties')
	})
})

describe('frankendesk organisation page', () => {
	/**
	 * @return {object} ClientDetail with the set's delta merged over it.
	 */
	function clientDetail() {
		const base = bundled.pages.find((page) => page.id === 'ClientDetail')
		const merged = applyInstanceDelta({ menu: [], pages: [base] }, delta())
		return merged.pages.find((page) => page.id === 'ClientDetail').config
	}

	it('reads as board PqOrganisation in the header', () => {
		const config = clientDetail()
		expect(config.breadcrumb).toEqual({
			label: 'Organisaties',
			route: 'Clients',
			query: { type: 'organization' },
		})
		expect(config.typePill.labels.overheid).toBe('Gemeente')
		expect(config.statusPill.countFrom).toBeNull()
		expect(config.statusPill.field).toBe('lifecycleStage')
		expect(config.statusPill.labels.customer).toBe('In onboarding')
		expect(config.headerFields).toEqual([
			{ key: 'customerNumber', format: 'mono' },
		])
		expect(config.band.map((entry) => entry.widgetId)).toEqual([
			'client-merged-away',
			'client-locked',
		])
	})

	it('has the board tabs, each over a widget the page declares', () => {
		const config = clientDetail()
		const ids = new Set(config.widgets.map((widget) => widget.id))
		const panels = config.widgets.find((widget) => widget.id === 'client-panels')
		expect(panels.content.tabs.map((tab) => tab.label)).toEqual([
			'Overzicht',
			'Contactpersonen',
			'Zaken',
			'Contactmomenten',
			'Documenten',
		])
		for (const tab of panels.content.tabs) {
			for (const id of tab.widgetIds || [tab.widgetId]) {
				expect(ids.has(id)).toBe(true)
			}
		}
		expect(panels.type).toBe('tabs')
	})

	it('retitles the cards and keeps their sources', () => {
		const byId = Object.fromEntries(
			clientDetail().widgets.map((widget) => [widget.id, widget]),
		)
		expect(byId['client-organisation-card'].title).toBe('Kerngegevens')
		expect(byId['client-organisation-card'].type).toBe('facts')
		expect(
			byId['client-organisation-card'].content.fields.map(
				(field) => field.label,
			),
		).toEqual(['Officiële naam', 'Soort', 'Land', 'Adres', 'Website', 'Taal'])
		expect(byId['client-quick-contacts'].content.schema).toBe('contact')
		expect(
			byId['client-quick-contacts'].content.columns.map(
				(column) => column.label,
			),
		).toEqual(['Naam', 'Functie', 'E-mail'])
		expect(byId['client-cases'].title).toBe('Zaken')
		expect(byId['client-cases'].content.endpointSource.url).toContain('/cases')
		expect(byId['client-latest-moments'].title).toBe('Contactmomenten')
		expect(byId['client-notes'].title).toBe('Notities')
	})

	it('drops the side cards the board does not draw and names nothing missing', () => {
		const base = bundled.pages.find((page) => page.id === 'ClientDetail')
		const ids = clientDetail().sideColumn.map((entry) =>
			typeof entry === 'string' ? entry : entry.id,
		)
		expect(ids).not.toContain('side-kvk')
		expect(ids).not.toContain('side-open-case')
		expect(ids).toContain('side-main-contact')
		expect(ids).toContain('client-notes')
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		applyInstanceDelta({ menu: [], pages: [base] }, { pages: delta().pages })
		expect(warn).not.toHaveBeenCalled()
		warn.mockRestore()
	})
})

describe('frankendesk contact moments and notes', () => {
	/**
	 * @spec openspec/changes/frankendesk-organisation-moments-notes/specs/example-data/spec.md
	 * @return {object} The client-latest-moments widget with the set's delta merged over it.
	 */
	function feed() {
		const base = bundled.pages.find((page) => page.id === 'ClientDetail')
		const merged = applyInstanceDelta({ menu: [], pages: [base] }, delta())
		return merged.pages
			.find((page) => page.id === 'ClientDetail')
			.config.widgets.find((widget) => widget.id === 'client-latest-moments')
	}

	it('seeds six moments of Stadt Freiburg, each with a contact person and a channel the feed maps', () => {
		const moments = set.objects.filter(
			(object) =>
				object.schema === 'ticket'
				&& object.data.ticketType === 'interaction',
		)
		expect(moments).toHaveLength(6)
		const mapped = Object.keys(feed().content.pill.labels)
		for (const moment of moments) {
			expect(moment.data.client).toBe('{{object:fd-client-freiburg.id}}')
			expect(mapped).toContain(moment.data.channel)
			expect(moment.data.contact).toMatch(
				/^\{\{object:fd-contact-[a-z]+\.id\}\}$/,
			)
			expect(
				set.objects.some(
					(object) =>
						`{{object:${object.key}.id}}` === moment.data.contact,
				),
			).toBe(true)
		}
	})

	it('shows the newest four with the channel as the board pill, keeping the feed source', () => {
		const content = feed().content
		expect(content.limit).toBe(4)
		expect(content.schema).toBe('ticket')
		expect(content.filter).toEqual({
			client: '@objectId',
			ticketType: 'interaction',
		})
		expect(content.sort).toEqual({ field: 'occurredAt', dir: 'desc' })
		expect(content.pill).toEqual({
			field: 'channel',
			labels: {
				chat: 'Chat',
				email: 'E-mail',
				video: 'Gesprek',
				phone: 'Telefoon',
			},
			variant: 'default',
		})
		expect(content.headerLink).toEqual({
			label: 'Alles',
			href: '#client-contact-moments-tab',
		})
		expect(Object.keys(content.icon.map)).toEqual(
			expect.arrayContaining(['chat', 'email', 'phone', 'video']),
		)
	})

	it('leaves the bundled feed unchanged without the set', () => {
		const base = bundled.pages
			.find((page) => page.id === 'ClientDetail')
			.config.widgets.find((widget) => widget.id === 'client-latest-moments')
		expect(base.content.limit).toBe(3)
		expect(base.content.pill).toBeUndefined()
	})

	it('puts two notes on Stadt Freiburg, by Inês and Sofia', () => {
		expect(set.notes.map((note) => note.data.user)).toEqual([
			'{{cast:ines.uid}}',
			'{{cast:sofia.uid}}',
		])
		for (const note of set.notes) {
			expect(note.data.objectUuid).toBe('{{object:fd-client-freiburg.id}}')
			expect(note.data.message.length).toBeGreaterThan(0)
			expect(note.data.createdAt).toMatch(/^\{\{datetime:-\d+ \d\d:\d\d\}\}$/)
		}
	})
})
