/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote a salesperson makes from a lead (PqQuote): its schemas and
 * its page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(file) {
	return JSON.parse(readFileSync(resolve(__dirname, '../..', file), 'utf8'))
}
const register = read('lib/Settings/register.d/97-quotes.json')
const pages = read('src/manifest.d/82-quotes.json').pages
const detail = pages.find((p) => p.id === 'QuoteDetail')

describe('quote schemas', () => {
	const { schemas, registers } = register.components

	it('uses slugs no other app owns, and joins the pipelinq register', () => {
		expect(Object.keys(schemas)).toEqual(['salesQuote', 'salesQuoteLine'])
		expect(registers.pipelinq.schemas).toEqual(['salesQuote', 'salesQuoteLine'])
	})

	it('moves a quote from draft through sent to accepted or rejected', () => {
		const lifecycle =
			schemas.salesQuote.configuration['x-openregister-lifecycle']
		expect(lifecycle.initial).toBe('draft')
		expect(lifecycle.transitions.send).toEqual(
			expect.objectContaining({ from: ['draft'], to: 'sent' }),
		)
		expect(lifecycle.transitions.accept.from).toEqual(['sent'])
		expect(lifecycle.transitions.toOrder.from).toEqual(['accepted'])
	})

	it('hangs a line on its quote and optionally on a catalogue product', () => {
		const line = schemas.salesQuoteLine
		expect(line.properties.quote.$ref).toBe('salesQuote')
		expect(line.properties.product.$ref).toBe('product')
		expect(line.required).toEqual(['quote', 'description'])
	})
})

describe('quote page', () => {
	it('edits the quote, lists its lines with their totals, and ends with notes', () => {
		expect(detail.config.layout.map((item) => item.widgetId)).toEqual([
			'quote-facts',
			'quote-lines',
			'quote-notes',
		])
		const lines = detail.config.widgets.find((w) => w.id === 'quote-lines')
		expect(lines.content).toMatchObject({
			schema: 'salesQuoteLine',
			filter: { quote: '@objectId' },
			allowCreate: true,
			allowEdit: true,
		})
	})

	it('sends a draft to the client through the lifecycle', () => {
		const send = detail.config.headerActions.find((a) => a.id === 'send-quote')
		expect(send.payload).toEqual({ action: 'send' })
		expect(detail.config.primaryActionByStage).toEqual({ draft: 'send-quote' })
		expect(detail.config.sideColumn).toEqual([
			'side-status',
			'side-client',
			'side-history',
		])
	})
})

describe('quote page as the PqQuote board draws it', () => {
	const widget = (id) => detail.config.widgets.find((w) => w.id === id)

	it('names the quote by its number and title', () => {
		expect(detail.config.titleTemplate).toBe('{number} {title}')
	})

	it('makes Send to client the primary button of a draft, beside no Edit or Follow', () => {
		expect(detail.config.quickActions || []).not.toContain('send-quote')
		expect(detail.config.showEditAction).toBe(false)
		expect(detail.config.follow).toBe(false)
	})

	it('ends the lines with the catalogue note the list widget reads', () => {
		const lines = widget('quote-lines').content
		expect(lines.footnote).toBe(
			'Products come from the catalogue at their current price. A line of your own is for work the catalogue does not hold.',
		)
		expect(lines).not.toHaveProperty('footerNote')
	})

	it('lists what changed in the history, not who read the quote', () => {
		expect(widget('side-history').content).toMatchObject({
			excludeActions: ['read'],
			layout: 'stacked',
		})
	})
})

describe('quote page parts as the PqQuote board draws them', () => {
	const widget = (id) => detail.config.widgets.find((w) => w.id === id)
	const nl = JSON.parse(
		readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
	).translations

	it('puts the status pill first, then the version pill', () => {
		expect(detail.config.typePill).toMatchObject({ field: 'status' })
		expect(detail.config.statusPill).toEqual({
			text: 'Version {version}',
			variant: 'primary',
		})
		expect(nl['Version {version}']).toBe('Versie {version}')
	})

	it('says a draft is not sent yet, and when a sent quote went out', () => {
		expect(detail.config.headerMeta).toBe('prices excl. VAT')
		// Accepted and opened-by-the-client lines lead (#4617), then draft and sent.
		expect(detail.config.headerMetaWhen).toEqual(
			expect.arrayContaining([
				{
					when: { field: 'status', value: 'draft' },
					text: 'not sent yet · prices excl. VAT',
				},
				{
					when: { field: 'sentAt', op: 'notEmpty' },
					text: 'sent {sentAt|date} · prices excl. VAT',
				},
			]),
		)
		expect(nl['not sent yet · prices excl. VAT']).toBe(
			'nog niet verstuurd · prijzen excl. btw',
		)
	})

	it('lists the stages in the Status card, the current one marked', () => {
		const status = widget('side-status')
		expect(status.type).toBe('sections')
		const stages = detail.config.widgets.find(
			(w) => w.id === status.content.sections[0].widgetId,
		)
		expect(stages.type).toBe('stages')
		expect(stages.content).toMatchObject({
			currentField: 'status',
			variant: 'list',
			transition: false,
		})
		expect(stages.content.stages.map((s) => s.id)).toEqual([
			'draft',
			'sent',
			'accepted',
			'rejected',
			'expired',
		])
		expect(stages.content.stages[4].hint).toBe('after 30 days')
		expect(nl['after 30 days']).toBe('na 30 dagen')
		expect(nl['you are here']).toBeUndefined()
	})

	it('offers converting to an order once accepted, below the stages', () => {
		const order = detail.config.widgets.find(
			(w) => w.id === widget('side-status').content.sections[1].widgetId,
		)
		// Convert to order makes a request for the quote and moves it to ordered (product-catalog-quoting, quote-to-order conversion).
		expect(order.content.actions[0]).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/pipelinq/api/quotes/@objectId/request',
			visibleWhen: { field: 'status', value: 'accepted' },
		})
		expect(order.content.actions[1]).toMatchObject({
			type: 'navigate',
			label: 'Open the request',
			target: '/tickets/@object.request',
		})
		expect(order.content.actions[2]).toMatchObject({
			label: 'Convert again',
			payload: { force: true },
			confirm: true,
			confirmTitle: 'This quote has already been converted',
		})
		expect(order.content.footnote).toBe(
			'Convert to order is available once the client accepts the quote.',
		)
	})

	it('runs the lines edge to edge with a second add and the totals under them', () => {
		const lines = widget('quote-lines').content
		expect(lines).toMatchObject({
			tableBleed: true,
			rowTitle: 'strong',
			createDefaults: { kind: 'catalogue' },
		})
		expect(lines.addActions).toEqual([
			{
				label: 'Add own line',
				icon: 'Pencil',
				createDefaults: { kind: 'own' },
			},
		])
		// The per-rate rows (vatBreakdown.N) show only on a quote with lines at more than one rate.
		expect(lines.totals.map((t) => t.path)).toEqual([
			'subtotal',
			'vatAmount',
			'vatBreakdown.0.amount',
			'vatBreakdown.1.amount',
			'vatBreakdown.2.amount',
			'total',
		])
		expect(lines.totals[5].emphasis).toBe(true)
		expect(detail.config.layout.map((item) => item.widgetId)).not.toContain(
			'quote-totals',
		)
	})
})

describe('the quote PDF', () => {
	const nl = JSON.parse(
		readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
	).translations

	it('offers "Voorbeeld pdf" beside the header actions while a template can make it', () => {
		const action = detail.config.headerActions.find((a) => a.id === 'quote-pdf')
		expect(action).toMatchObject({
			type: 'navigate',
			label: 'Preview PDF',
			target: '/index.php/apps/pipelinq/api/records/salesQuote/@objectId/document',
			visibleWhen: {
				endpoint: '/apps/pipelinq/api/records/salesQuote/document-template',
				field: 'available',
				op: 'eq',
				value: true,
			},
		})
		expect(detail.config.quickActions).toContain('quote-pdf')
		expect(nl['Preview PDF']).toBe('Voorbeeld pdf')
	})

	it('routes the document endpoints', () => {
		const routes = readFileSync(
			resolve(__dirname, '../../appinfo/routes.php'),
			'utf8',
		)
		expect(routes).toContain("'url' => '/api/records/{schema}/{id}/document'")
		expect(routes).toContain(
			"'url' => '/api/records/{schema}/document-template'",
		)
	})
})

describe('the quote form, line names and the VAT rate', () => {
	const nl = JSON.parse(
		readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
	).translations
	const part = JSON.parse(
		readFileSync(
			resolve(
				__dirname,
				'../../lib/Settings/register.d/99-zzzzz-quote-name-and-vat-rate.json',
			),
			'utf8',
		),
	).components.schemas
	const widget = (id) => detail.config.widgets.find((w) => w.id === id)

	it("draws the quote's facts as the board's form, each with what it is for", () => {
		const facts = widget('quote-facts').content
		expect(facts.fieldLook).toBe('input')
		expect(facts.columns).toBe(3)
		expect(facts.overrides.title.hint).toBe('Printed on the PDF')
		expect(facts.overrides.sentAt).toMatchObject({
			editable: false,
			hint: 'Set when it is sent',
			emptyValue: 'Not yet sent',
		})
		for (const field of facts.include) {
			expect(typeof facts.overrides[field].hint).toBe('string')
		}
		expect(nl['Printed on the PDF']).toBe('Staat op de pdf')
		expect(nl['Not yet sent']).toBe('Nog niet verstuurd')
	})

	it('gives a line a name of its own, and lists name and description apart', () => {
		expect(part.salesQuoteLine.properties.name).toMatchObject({ type: 'string' })
		const columns = widget('quote-lines').content.columns.map((c) => c.key)
		expect(columns).toEqual([
			'name',
			'description',
			'quantity',
			'unitPrice',
			'discount',
			'total',
		])
	})

	it('keeps the VAT rate on the quote and names the rates in the totals', () => {
		expect(part.salesQuote.properties.vatRate).toMatchObject({
			type: 'number',
			default: 21,
		})
		expect(part.salesQuote.version).toBe('1.1.0')
		expect(part.salesQuoteLine.version).toBe('1.1.0')
		const vat = widget('quote-lines').content.totals.find(
			(t) => t.path === 'vatAmount',
		)
		// The line roll-up stores the rates as vatLabel ("21%", or "9%, 21%" with a line at its own rate).
		expect(vat.label).toBe('VAT {vatLabel}')
		expect(nl['VAT {vatLabel}']).toBe('Btw {vatLabel}')
		expect(nl['Of which {vatBreakdown.0.rate}%']).toBe(
			'Waarvan {vatBreakdown.0.rate}%',
		)
	})
})

describe('the Product cell of a line without a name', () => {
	const nl = JSON.parse(
		readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
	).translations

	it("reads the line's name, else the linked product's name, else its description, with the kind under it", () => {
		const product = detail.config.widgets.find((w) => w.id === 'quote-lines')
			.content.columns[0]
		expect(product).toMatchObject({
			key: 'name',
			firstOf: ['name', 'product.name', 'description'],
			secondary: '{kind}',
			secondaryLabels: {
				kind: { catalogue: 'Catalogue product', own: 'Own line' },
			},
		})
		expect(nl['Catalogue product']).toBe('Catalogusproduct')
		expect(nl['Own line']).toBe('Eigen regel')
	})
})

describe('the quote page leftovers against PqQuote', () => {
	const widget = (id) => detail.config.widgets.find((w) => w.id === id)
	const cell = (id) => detail.config.layout.find((item) => item.widgetId === id)
	const nl = JSON.parse(
		readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
	).translations

	it('gives the quote card room for all eight fields, so none fold away', () => {
		expect(widget('quote-facts').content.include).toHaveLength(8)
		expect(cell('quote-facts')).toMatchObject({ gridY: 0, gridHeight: 6 })
		expect(cell('quote-lines')).toMatchObject({ gridY: 6, gridHeight: 7 })
		expect(cell('quote-notes').gridY).toBe(
			cell('quote-lines').gridY + cell('quote-lines').gridHeight,
		)
	})

	it('writes the history in words on compact rows', () => {
		const history = widget('side-history').content
		expect(history).toMatchObject({
			layout: 'stacked',
			density: 'compact',
			actionLabels: { create: 'Created by {actor}', update: 'Updated' },
		})
		expect(history.changeLabels.map((rule) => rule.to)).toEqual([
			'sent',
			'accepted',
			'rejected',
			'ordered',
		])
		expect(nl['Created by {actor}']).toBe('Aangemaakt door {actor}')
		for (const rule of history.changeLabels) {
			expect(nl[rule.label]).toBeTruthy()
		}
	})
})
