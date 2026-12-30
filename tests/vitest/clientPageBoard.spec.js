/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PqCustomer header and Contract card: Log contact is the client page's
 * primary button at the right end of the header, and an organisation's side
 * column shows its running sales contract.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const nl = read('l10n/source/nl.json').translations
const contract = read('lib/Settings/register.d/96-contract-renewal.json').components.schemas.salesContract.properties
const config = manifest.pages.find((page) => page.id === 'ClientDetail').config
const sideIds = config.sideColumn.map((entry) =>
	typeof entry === 'string' ? entry : entry.id,
)
const card = config.sideColumn.find((entry) => entry.id === 'side-contract')

describe('ClientDetail header', () => {
	it('draws Log contact as the primary button, last among the quick actions', () => {
		const logContact = config.headerActions.find((action) => action.id === 'log-contact')
		expect(logContact.variant).toBe('primary')
		expect(config.quickActions.at(-1)).toBe('log-contact')
		expect(config.quickActions).toContain('new-request')
	})
})

describe('ClientDetail contract card', () => {
	it('stands under the open tickets, on an organisation only', () => {
		expect(sideIds.indexOf('side-contract')).toBe(sideIds.indexOf('side-open-ticket') + 1)
		expect(card.visibleWhen).toEqual({ field: 'type', op: 'eq', value: 'organization' })
		expect(nl[card.title]).toBe('Contract')
	})

	it('lists the running contract that ends first, with its number and end date', () => {
		const content = card.content
		expect(content).toMatchObject({
			register: 'pipelinq',
			schema: 'salesContract',
			filter: { clientRef: '@objectId', status: { in: ['active', 'expiring'] } },
			sort: { field: 'endDate', dir: 'asc' },
			limit: 1,
			rowRoute: 'ContractDetail',
		})
		expect(content.title).toBe('{title}')
		expect(content.meta.parts).toEqual(['{contractNumber}'])
		expect(content.trailing).toEqual(['Ends {endDate|date}'])
		for (const status of content.filter.status.in) {
			expect(contract.status.enum).toContain(status)
		}
		for (const field of ['clientRef', 'endDate', 'contractNumber', 'title']) {
			expect(contract[field]).toBeDefined()
		}
		expect(manifest.pages.concat(read('src/manifest.d/96-contracts.json').pages ?? []).some((page) => page.id === 'ContractDetail')).toBe(true)
	})

	it('reads in Dutch', () => {
		expect(nl['Ends {endDate|date}']).toBe('Loopt af op {endDate|date}')
		expect(nl[card.content.emptyText]).toBe('Geen lopend contract')
	})
})

describe('ClientDetail portal button', () => {
	it('opens the portal from the header, first among the quick actions, when the client names one', () => {
		const portal = config.headerActions.find((action) => action.id === 'open-portal')
		expect(portal.type).toBe('navigate')
		expect(portal.visibleWhen).toEqual({ field: 'portal', op: 'notEmpty' })
		expect(config.quickActions[0]).toBe('open-portal')
		expect(nl[portal.label]).toBe('Het portaal openen')
	})
})

describe('ClientDetail Contract tab', () => {
	it('lists the contracts under their own tab, on an organisation only', () => {
		const strip = config.widgets.find((widget) => widget.id === 'client-panels')
		const tab = strip.content.tabs.find((entry) => entry.id === 'client-contract-tab')
		expect(tab.widgetId).toBe('client-contracts')
		expect(tab.visibleWhen).toEqual({ field: 'type', op: 'eq', value: 'organization' })
		expect(nl[tab.label]).toBe('Contract')
	})
})
