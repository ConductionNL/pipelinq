/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ClientDetail as PqCustomer and PqOrganisation draw it: one row of six figures
 * (label and value only), the tab strip under it in the boards' order and
 * words, sales in its own tab instead of the side column.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations
const config = manifest.pages.find((page) => page.id === 'ClientDetail').config
const widget = (id) => config.widgets.find((entry) => entry.id === id)

describe('ClientDetail as the boards draw it', () => {
	it('lays the six figures out in one row above the tabs', () => {
		const row = config.band
			.filter((entry) => entry.span === 2)
			.map((entry) => entry.widgetId)
		expect(row).toEqual([
			'client-summary-open-tickets',
			'client-summary-new-requests',
			'client-summary-sla-breached',
			'client-summary-sla-at-risk',
			'client-summary-open-leads',
			'client-summary-last-activity',
		])
		expect(
			config.layout.find((item) => item.widgetId === 'client-panels').gridY,
		).toBe(0)
	})

	it("draws each figure as its label and value, in the boards' words", () => {
		const labels = [
			'client-summary-open-tickets',
			'client-summary-new-requests',
			'client-summary-sla-breached',
			'client-summary-sla-at-risk',
			'client-summary-open-leads',
			'client-summary-last-activity',
		].map((id) => widget(id).content)
		expect(labels.every((content) => content.caption === undefined)).toBe(true)
		expect(labels.map((content) => nl[content.label])).toEqual([
			'Openstaande zaken',
			'Nieuwe verzoeken',
			'Termijn verstreken',
			'Termijn in gevaar',
			'Open leads',
			'Laatste activiteit',
		])
		expect(widget('client-summary-last-activity').content.format).toEqual({
			style: 'date',
		})
	})

	it('orders the tabs as the boards do, contact persons for an organisation and sales for a resident, then the quotes (product-catalog-quoting client-quote-history)', () => {
		const tabs = widget('client-panels').content.tabs
		expect(tabs.map((tab) => nl[tab.label])).toEqual([
			'Overzicht',
			'Zaken',
			'Tickets',
			'Contactpersonen',
			'Contactmomenten',
			'Verkoop',
			'Offertes',
			'Documenten',
			'Klantkamer',
			'Geschiedenis',
		])
		expect(tabs[3].visibleWhen).toEqual({
			field: 'type',
			op: 'eq',
			value: 'organization',
		})
		expect(tabs[5].visibleWhen).toEqual({
			field: 'type',
			op: 'eq',
			value: 'person',
		})
	})

	it('keeps the sales figures and the files out of the side column', () => {
		expect(config.sideColumn).not.toContain('client-kpis-sales')
		expect(config.sideColumn).not.toContain('client-files')
	})
})

describe('ClientDetail overview as the boards draw it', () => {
	it("opens on the resident or organisation card, the administrator's own fields, the tickets and the latest contact moments", () => {
		const overview = widget('client-panels').content.tabs[0]
		expect(overview.widgetIds).toEqual([
			'client-person-card',
			'client-organisation-card',
			'client-other-details',
			'client-cases',
			'client-tickets',
			'client-latest-moments',
			'client-found-us',
			'client-touchpoints',
			'client-activity',
		])
		expect(widget('client-person-card').visibleWhen).toEqual({
			field: 'type',
			op: 'eq',
			value: 'person',
		})
		expect(widget('client-organisation-card').visibleWhen).toEqual({
			field: 'type',
			op: 'eq',
			value: 'organization',
		})
		expect(
			widget('client-person-card').content.fields.map(
				(field) => nl[field.label],
			),
		).toEqual([
			'Naam',
			'Voornamen',
			'Achternaam',
			'Geboortedatum',
			'Woonadres',
			'Omschrijving',
			'Soort partij',
		])
		expect(
			widget('client-organisation-card').content.fields.map(
				(field) => nl[field.label],
			),
		).toEqual([
			'Handelsnaam',
			'KVK-nummer',
			'Rechtsvorm',
			'Adres',
			'Land',
			'Prijslijst',
			'Soort partij',
		])
	})

	it('draws the tickets as ruled rows with a pill and the date at the end', () => {
		const content = widget('client-tickets').content
		expect(content.presentation).toBe('rows')
		expect(content.trailing).toEqual([
			'Done {resolvedAt|date}',
			'By {slaDeadline|date}',
		])
		// The link says one ticket in the singular and leaves out 'Alle' for it (#4689).
		expect(nl[content.headerLink.label]).toBe(
			'{total||Alle }{total} {total|ticket|tickets} bekijken',
		)
	})

	it('draws the latest contact moments as a feed', () => {
		const content = widget('client-latest-moments').content
		expect(content.presentation).toBe('feed')
		expect(content.limit).toBe(3)
		expect(nl[content.headerNote]).toBe('{total} in totaal')
	})

	it('offers Log contact and New request for this client in the header', () => {
		const actions = config.headerActions.map((action) => action.id)
		expect(actions.slice(0, 2)).toEqual(['log-contact', 'new-request'])
		expect(config.headerActions[1].props).toEqual({ clientId: '@objectId' })
	})
})

describe('ClientDetail side column as the boards draw it', () => {
	const ids = config.sideColumn.map((card) =>
		typeof card === 'string' ? card : card.id,
	)
	const card = (id) =>
		config.sideColumn.find(
			(entry) => typeof entry === 'object' && entry.id === id,
		)

	it("keeps the boards' order: resident cards, organisation cards, then the shared ones", () => {
		expect(ids.slice(0, 9)).toEqual([
			'side-reach',
			'side-identity',
			'side-address',
			'side-kvk',
			'side-main-contact',
			'side-open-case',
			'side-open-ticket',
			'client-channels',
			'client-relationships',
		])
	})

	it('shows the resident cards for a resident and the organisation cards for an organisation', () => {
		for (const id of ['side-reach', 'side-identity', 'side-address']) {
			expect(card(id).visibleWhen).toEqual({
				field: 'type',
				op: 'eq',
				value: 'person',
			})
		}
		for (const id of ['side-kvk', 'side-main-contact', 'side-open-ticket']) {
			expect(card(id).visibleWhen).toEqual({
				field: 'type',
				op: 'eq',
				value: 'organization',
			})
		}
	})

	it("titles the cards in the boards' words", () => {
		expect(
			[
				'side-reach',
				'side-identity',
				'side-address',
				'side-kvk',
				'side-open-ticket',
				'side-history',
			].map((id) => nl[card(id).title]),
		).toEqual([
			'Bereikbaar via',
			'Identiteit',
			'Woonadres',
			'KVK en adres',
			'Open tickets',
			'Geschiedenis',
		])
		expect(config.recordLastChange).toBe(true)
	})

	it('names every preferred channel the client schema allows, in words (Anna de Vries read "whatsapp")', () => {
		const channelDetails = JSON.parse(
			fs.readFileSync(
				path.join(
					ROOT,
					'lib/Settings/register.d/16-contact-channel-details.json',
				),
				'utf8',
			),
		)
		const allowed = JSON.stringify(channelDetails).match(
			/"preferredChannel":\{[^}]*"enum":(\[[^\]]*\])/,
		)
		const map = card('side-reach').content.fields.find(
			(field) => field.key === 'preferred',
		).map
		for (const value of JSON.parse(allowed[1])) {
			expect(map[value], value).toBeTruthy()
			expect(nl[map[value]], value).toBeTruthy()
		}
		expect(nl[map.whatsapp]).toBe('WhatsApp')
	})
})
