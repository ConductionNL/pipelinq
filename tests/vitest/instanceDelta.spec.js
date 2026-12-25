/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The install's own manifest delta (app setting `manifest_delta`) renames and
 * removes menu items and retitles pages, and never stops the app from booting.
 * mergeManifestDelta is the library's real module, loaded from its file.
 *
 * @spec openspec/specs/navigation-ia/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', async () => {
	const { mergeManifestDelta } =
		await import('@conduction/nextcloud-vue/src/utils/mergeManifestDelta.js')
	return { mergeManifestDelta }
})

const { applyInstanceDelta } = await import('../../src/services/instanceDelta.js')
const { matchQueryPreset } =
	await import('@conduction/nextcloud-vue/src/utils/queryPresets.js')
const kvkSet = (await import('../../lib/Settings/example-sets/kvk.json')).default

/**
 * @return {object} A small built manifest.
 */
function manifest() {
	return {
		menu: [
			{ id: 'Clients', label: 'Residents and businesses', route: 'Clients' },
			{
				id: 'OrganisationsMenu',
				label: 'Organisations',
				route: 'Clients',
				query: { type: 'organization' },
			},
			{ id: 'AppointmentsMenu', label: 'Appointments', route: 'Bookings' },
		],
		pages: [
			{
				id: 'Clients',
				route: '/clients',
				title: 'Residents and businesses',
				config: { schema: 'client' },
			},
		],
	}
}

describe('applyInstanceDelta', () => {
	it('renames, filters and removes menu items and retitles a page', () => {
		const merged = applyInstanceDelta(manifest(), {
			menu: [
				{ id: 'Clients', label: 'Personen', query: { type: 'person' } },
				{ id: 'OrganisationsMenu', label: 'Ondernemingen' },
				{ id: 'AppointmentsMenu', $op: 'remove' },
			],
			pages: [{ id: 'Clients', title: 'Relaties' }],
		})

		expect(merged.menu.map((item) => item.label)).toEqual([
			'Personen',
			'Ondernemingen',
		])
		expect(merged.menu[0].query).toEqual({ type: 'person' })
		expect(merged.menu[1].query).toEqual({ type: 'organization' })
		expect(merged.pages[0].title).toBe('Relaties')
		expect(merged.pages[0].config).toEqual({ schema: 'client' })
	})

	it('leaves the manifest as it is for no delta, an empty one or a list', () => {
		const base = manifest()
		expect(applyInstanceDelta(base, {})).toBe(base)
		expect(applyInstanceDelta(base, null)).toBe(base)
		expect(applyInstanceDelta(base, [1])).toBe(base)
		expect(applyInstanceDelta(base, 'menu')).toBe(base)
	})

	it('warns about entries the build does not have and merges the rest', () => {
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		const merged = applyInstanceDelta(manifest(), {
			menu: [
				{ id: 'Municipalities', $op: 'remove' },
				{ id: 'Clients', label: 'Personen' },
			],
		})

		expect(merged.menu[0].label).toBe('Personen')
		expect(merged.menu).toHaveLength(3)
		expect(warn).toHaveBeenCalled()
		warn.mockRestore()
	})

	it('gives the kvk story its Personen and Ondernemingen views and the way back from an organisation', () => {
		const entry = kvkSet.appConfig.find((item) => item.key === 'manifest_delta')
		const base = manifest()
		base.pages.push({
			id: 'OrganisationDetail',
			route: '/organisations/:id',
			type: 'detail',
			title: 'Organisation',
			config: {
				schema: 'client',
				breadcrumb: { label: 'Residents and businesses', route: 'Clients' },
			},
		})
		const merged = applyInstanceDelta(base, JSON.parse(entry.value))

		const clients = merged.pages.find((page) => page.id === 'Clients')
		expect(clients.title).toBe('Relaties')
		expect(clients.config.schema).toBe('client')
		const presets = clients.config.queryPresets
		const organisations =
			presets[matchQueryPreset(presets, { type: 'organization' })]
		expect(organisations).toMatchObject({
			title: 'Ondernemingen',
			rowRoute: 'OrganisationDetail',
		})
		expect(presets[matchQueryPreset(presets, { type: 'person' })].title).toBe(
			'Personen',
		)
		expect(matchQueryPreset(presets, {})).toBe(-1)

		const organisation = merged.pages.find(
			(page) => page.id === 'OrganisationDetail',
		)
		expect(organisation.config.breadcrumb).toEqual({
			label: 'Ondernemingen',
			route: 'Clients',
			query: { type: 'organization' },
		})
		expect(organisation.config.schema).toBe('client')
	})
	it("gives the kvk story's running call its header actions, gated on interaction tickets", () => {
		const entry = kvkSet.appConfig.find((item) => item.key === 'manifest_delta')
		const base = manifest()
		const headerActions = [
			{ id: 'pass-on', type: 'open-form', label: 'Pass on' },
		]
		base.pages.push({
			id: 'TicketDetail',
			route: '/tickets/:id',
			type: 'detail',
			title: 'Ticket',
			config: { schema: 'ticket', headerActions },
		})
		const merged = applyInstanceDelta(base, JSON.parse(entry.value))

		const ticket = merged.pages.find((page) => page.id === 'TicketDetail')
		expect(ticket.config.headerActions).toEqual(headerActions)
		expect(ticket.config.quickActions.map((action) => action.label)).toEqual([
			'Doorverbinden',
			'Terugbelverzoek',
		])
		const live = {
			all: [
				{ field: 'ticketType', op: 'eq', value: 'interaction' },
				{ field: 'status', op: 'eq', value: 'in_progress' },
			],
		}
		for (const action of ticket.config.quickActions) {
			expect(action.visibleWhen).toEqual(live)
		}
		expect(ticket.config.quickActions[0].endpoint.url).toBe(
			'/apps/pipelinq/api/tickets/@objectId/pass-on',
		)
		expect(ticket.config.quickActions[1]).toMatchObject({
			schema: 'crmTask',
			props: { type: 'callbackRequest', contactMoment: '@objectId' },
		})
		expect(ticket.config.primaryActionByStage.in_progress).toMatchObject({
			type: 'transition',
			transition: 'close',
			label: 'Contactmoment afronden',
			visibleWhen: { field: 'ticketType', op: 'eq', value: 'interaction' },
		})
	})
	it("gives the kvk story's call its Gesprek panel: two subject pickers, the question and the answer", () => {
		const entry = kvkSet.appConfig.find((item) => item.key === 'manifest_delta')
		const base = manifest()
		const notes = {
			id: 'contact-notes',
			type: 'record-notes',
			content: { field: 'notes', outcome: { field: 'outcome', options: [] } },
		}
		const overview = {
			id: 'contact-overview',
			type: 'sections',
			content: {
				sections: [
					{ title: 'Contact details', widgetId: 'contact-details' },
				],
			},
		}
		base.pages.push({
			id: 'TicketDetail',
			route: '/tickets/:id',
			type: 'detail',
			title: 'Ticket',
			config: { schema: 'ticket', widgets: [overview, notes] },
		})
		const merged = applyInstanceDelta(base, JSON.parse(entry.value))

		const widgets = merged.pages.find((page) => page.id === 'TicketDetail')
			.config.widgets
		const byId = Object.fromEntries(widgets.map((widget) => [widget.id, widget]))
		expect(byId['contact-overview'].type).toBe('sections')
		expect(
			byId['contact-overview'].content.sections.map(
				(section) => section.widgetId,
			),
		).toEqual(['contact-question', 'contact-notes', 'contact-request'])
		expect(byId['contact-question']).toMatchObject({
			type: 'record-notes',
			visibleWhen: { field: 'ticketType', op: 'eq', value: 'interaction' },
		})
		expect(byId['contact-question'].content.field).toBe('description')
		expect(
			byId['contact-question'].content.pickers.map((picker) => [
				picker.field,
				picker.label,
			]),
		).toEqual([
			['category', 'Onderwerp'],
			['disposition_subject', 'Tweede onderwerp'],
		])
		const categories = kvkSet.objects
			.filter((object) => object.schema === 'ticketCategory')
			.map((object) => object.data.key)
		expect(
			byId['contact-question'].content.pickers[0].options.map(
				(option) => option.value,
			),
		).toEqual(categories)
		expect(byId['contact-notes'].content).toMatchObject({
			field: 'notes',
			label: 'Antwoord en afspraak',
			outcome: { field: 'outcome' },
		})

		const call = kvkSet.objects.find(
			(object) => object.key === 'kvk-contactmoment-tim-gesprek',
		).data
		expect(categories).toContain(call.category)
		expect(categories).toContain(call.disposition_subject)
		expect(call.notes).not.toBe('')
	})
	it("names the kvk call's side cards Ondernemer and Onderneming and keeps the rest of the column", () => {
		const entry = kvkSet.appConfig.find((item) => item.key === 'manifest_delta')
		const base = manifest()
		const sideColumn = [
			{
				id: 'call-person',
				type: 'facts',
				title: 'Caller',
				content: { fields: [{ path: 'name' }] },
			},
			{
				id: 'side-cm-client',
				type: 'facts',
				title: 'Client',
				visibleWhen: { field: 'ticketType', op: 'eq', value: 'interaction' },
				content: {
					source: {
						register: 'pipelinq',
						schema: 'client',
						id: '@object.client',
					},
					fields: [{ path: 'name' }],
					link: {
						label: 'Client page, {count} earlier contacts',
						route: {
							name: 'ClientDetail',
							params: { id: '@object.client' },
						},
					},
				},
			},
			'ticket-related',
			{ id: 'side-cm-handling', type: 'facts', title: 'Handling' },
		]
		base.pages.push({
			id: 'TicketDetail',
			route: '/tickets/:id',
			type: 'detail',
			title: 'Ticket',
			config: { schema: 'ticket', sideColumn },
		})
		const merged = applyInstanceDelta(base, JSON.parse(entry.value))

		const column = merged.pages.find((page) => page.id === 'TicketDetail').config
			.sideColumn
		expect(
			column.map((card) => (typeof card === 'string' ? card : card.title)),
		).toEqual(['Ondernemer', 'Onderneming', 'ticket-related', 'Handling'])
		expect(column[0].content).toEqual({ fields: [{ path: 'name' }] })
		const company = column[1]
		expect(company.type).toBe('facts')
		expect(company.visibleWhen).toEqual({
			field: 'ticketType',
			op: 'eq',
			value: 'interaction',
		})
		expect(
			company.content.fields.map((field) => field.label).filter(Boolean),
		).toEqual([
			'KVK-nummer',
			'Vestigingsnummer',
			'Activiteit (SBI)',
			'Bezoekadres',
		])
		expect(company.content.link.route).toEqual({
			name: 'OrganisationDetail',
			params: { id: '@object.client' },
		})
		expect(company.content.link.label).toBe('Open')
	})
})
