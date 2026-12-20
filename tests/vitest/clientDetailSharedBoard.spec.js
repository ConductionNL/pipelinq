/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The parts boards PqCustomer and PqOrganisation share on ClientDetail: Log
 * contact and New request as header buttons, the contact strip and the six
 * figures in a band across the page (the side column starts at the tabs),
 * the type pill in teal, and the contact channels and relations compact in
 * the side column.
 *
 * @spec openspec/changes/client-page-as-the-relation-boards/specs/client-detail/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const registrySource = fs.readFileSync(path.join(ROOT, 'src/registry.js'), 'utf8')
const config = manifest.pages.find((page) => page.id === 'ClientDetail').config
const widget = (id) => config.widgets.find((entry) => entry.id === id)

const FIGURES = [
	'client-summary-open-tickets',
	'client-summary-new-requests',
	'client-summary-sla-breached',
	'client-summary-sla-at-risk',
	'client-summary-open-leads',
	'client-summary-last-activity',
]

describe('ClientDetail parts both client boards share', () => {
	it('shows Log contact and New request as header buttons', () => {
		expect(config.quickActions).toEqual(['log-contact', 'new-request'])
		const ids = config.headerActions.map((action) => action.id)
		expect(ids).toContain('log-contact')
		expect(ids).toContain('new-request')
	})

	it('draws the contact strip and the six figures across the page, above the tabs and the side column', () => {
		expect(config.band[0]).toEqual({
			widgetId: 'client-contact-strip',
			span: 12,
			chrome: 'bare',
		})
		// The merged-into line (decision 288) shows only on a merged-away client, under the strip.
		expect(config.band[1]).toEqual({
			widgetId: 'client-merged-away',
			span: 12,
			chrome: 'bare',
		})
		// The locked line (platform-record-lock) shows only on a locked client, under that.
		expect(config.band[2]).toEqual({
			widgetId: 'client-locked',
			span: 12,
			chrome: 'bare',
		})
		expect(config.band.slice(3, 3 + FIGURES.length)).toEqual(
			FIGURES.map((widgetId) => ({ widgetId, span: 2 })),
		)
		// The lead figures from the spec (open lead count, won leads, their count) sit on a second row.
		expect(config.band.slice(3 + FIGURES.length)).toEqual([
			{ widgetId: 'client-summary-open-lead-count', span: 4 },
			{ widgetId: 'client-summary-won-leads', span: 4 },
			{ widgetId: 'client-summary-won-lead-count', span: 4 },
		])
		expect(widget('client-contact-strip').type).toBe('PartyContactStripWidget')
		expect(config.layout.map((item) => item.widgetId)).toEqual(['client-panels'])
		expect(config.layout[0].gridY).toBe(0)
		expect(
			(config.bodyWidgets || []).map((entry) => entry.component),
		).not.toContain('PartyContactStrip')
	})

	it('prints each figure once: the tile draws its label, so the card carries no title', () => {
		FIGURES.forEach((id) => {
			expect(widget(id).title).toBeUndefined()
			expect(typeof widget(id).content.label).toBe('string')
		})
	})

	it('registers the contact strip as a widget the band can place', () => {
		expect(registrySource).toMatch(
			/PartyContactStripWidget:\s*\{\s*kind: 'widget'/,
		)
	})

	it('draws the resident pill in teal, as the boards do', () => {
		expect(config.typePill.colorMap).toMatchObject({
			person: 'teal',
			organization: 'teal',
		})
		expect(new Set(Object.values(config.typePill.colorMap))).toEqual(
			new Set(['teal']),
		)
	})

	it('names an organisation by its legal form, else by its type (PqOrganisation "Vereniging", PqCustomer "Inwoner")', () => {
		expect(config.typePill).toMatchObject({
			field: 'legalForm',
			fallbackField: 'type',
		})
		expect(config.typePill.labels).toMatchObject({
			vereniging: 'Association',
			person: 'Resident',
			organization: 'Organisation',
		})
	})

	it('lists the contact channels and relations compactly in the side column', () => {
		expect(config.sideColumn).toContain('client-channels')
		expect(config.sideColumn).toContain('client-relationships')
		expect(widget('client-channels').type).toBe('field-groups')
		expect(widget('client-relationships').type).toBe('object-links')
	})
})

describe('ClientDetail side column order', () => {
	it('ends as the boards do: history, e-mails, meetings, notes, the knowledge base, then related', () => {
		expect(config.sideColumnOrder).toBe('declared')
		const ids = config.sideColumn.map((entry) =>
			typeof entry === 'string' ? entry : entry.id,
		)
		expect(ids.slice(-6)).toEqual([
			'side-history',
			'client-email',
			'client-calendar',
			'client-notes',
			'side-knowledge',
			'client-related',
		])
	})
})
