/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The list boards' page sizes and row shape: PqCampaigns and PqContacts
 * show 5 rows a page, PqAppointments, PqOrganisations, PqTickets and
 * PqContactMoments 8, PqTemplates lists
 * its templates by name, PqTillShifts draws a row actions button on
 * every shift, and PqOrganisations fits its table in the card.
 *
 * @spec openspec/specs/declarative-view-system/spec.md
 */

import { describe, expect, it } from 'vitest'
import blasts from '../../src/manifest.d/75-marketing-blasts.json'
import campaigns from '../../src/manifest.d/78-marketing-campaigns.json'
import social from '../../src/manifest.d/78-social-publishing.json'
import searchIntelligence from '../../src/manifest.d/79-marketing-search-intelligence.json'
import bookings from '../../src/manifest.d/80-appointment-booking-admin.json'
import contracts from '../../src/manifest.d/96-contracts.json'
import manifest from '../../src/manifest.json'
import simple from '../../src/menu-layout.simple.json'

const page = (source, id) => source.pages.find((p) => p.id === id)
const simpleConfig = (id) => (page(simple, id) || {}).config || {}

describe('list page sizes', () => {
	it.each([
		['Campaigns', campaigns, 5],
		['Contacts', manifest, 5],
		['Bookings', bookings, 8],
		['Clients', manifest, 8],
		['Contracts', contracts, 8],
		['ConnectionAudit', searchIntelligence, 5],
		['SocialPosts', social, 4],
		['Tickets', manifest, 8],
	])('%s shows the board page size', (id, source, limit) => {
		expect(page(source, id).config.pagination).toEqual({ limit })
		expect(simpleConfig(id).pagination).toBeUndefined()
	})

	it('lists templates by name', () => {
		const config = page(blasts, 'Templates').config
		expect([config.sortKey, config.sortOrder]).toEqual(['name', 'asc'])
	})

	it('gives every cash shift a row actions button that opens it', () => {
		const config = page(manifest, 'CashShifts').config
		expect(config.actions).toEqual([
			{
				id: 'view',
				label: 'View',
				icon: 'EyeOutline',
				handler: 'navigate',
				route: 'CashShiftDetail',
			},
		])
		expect(simpleConfig('CashShifts').actions).toBeUndefined()
	})

	it('draws the organisations with the columns DqOrganisations draws, so the table fits its card', () => {
		const preset = simpleConfig('Clients').queryPresets.find(
			(p) => p.id === 'organisations',
		)
		expect(preset.columns.map((c) => c.key)).toEqual([
			'name',
			'kvkNumber',
			'legalForm',
			'place',
			'openCases',
			'openTickets',
			'lastContact',
		])
	})
})
