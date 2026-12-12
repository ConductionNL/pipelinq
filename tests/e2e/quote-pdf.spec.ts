/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote PDF follows board zuidwaard/DocOfferte (quote-pdf-follows-the-board task 4.2).
 *
 *   @e2e quote-pdf-follows-the-board::thirty-seventy
 *   @e2e quote-pdf-follows-the-board::footer-from-the-settings
 *   @e2e quote-pdf-follows-the-board::no-iban-no-label
 *
 * "Ahmed's quote reads like the board" needs the zuidwaard set and its Dutch
 * template; it was checked live (task 4.1), not here, because the e2e
 * instance carries no example set.
 *
 * The run seeds, through OpenRegister's object API, a client and a contact
 * with an email address, a lead on them, three products and three lines at
 * 0% VAT (the board's twelve panels, inverter and mounting, 4.750 euro) and
 * an open salesQuote carrying the title, the adviser and the payment term
 * "30% bij opdracht, 70% na oplevering". It sets the administration's sender
 * (name, KVK, VAT number, IBAN) through the settings API, sends the quote
 * through `POST /api/leads/{id}/quotes` with filinq's `quote-default`
 * template (pipelinq installs it when filinq is there), downloads the PDF
 * filed in Files over WebDAV and reads its text with pdf.js. A second send
 * with the IBAN cleared must print no IBAN label at all.
 *
 * Without filinq `GET /api/letters/templates` answers `available: false` and
 * the test skips rather than pass. With filinq, a missing `quote-default` is a
 * failure: the install step is what puts it there. The settings are put back
 * and everything the run made is removed afterwards.
 *
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
 * @spec openspec/changes/quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administration-s-settings-req-qpdf-003
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const API = '/index.php/apps/pipelinq/api'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const EMAIL = `e2e-quote-pdf-${RUN}@example.org`

/** The administration's sender the run prints; the IBAN passes the mod-97 check the settings save enforces. */
const SENDER = {
	receipt_company_name: `E2E Installaties ${RUN} B.V.`,
	receipt_company_kvk: '12345678',
	receipt_company_vat: 'NL123456789B01',
	receipt_company_iban: 'NL91 ABNA 0417 1643 00',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []
const files: string[] = []
let savedSettings: Record<string, string> | null = null

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(response.ok(), `creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * A pipeline to put the test lead on: a lead requires one.
 *
 * @return The pipeline id.
 */
async function anyPipeline(): Promise<string> {
	const response = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	expect(response.ok(), `reading the pipelines: ${response.status()}`).toBeTruthy()
	const pipeline = ((await response.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return String(pipeline.id ?? pipeline['@self']?.id)
}

/**
 * filinq's quote templates, or null when filinq is not there.
 *
 * @return The templates by slug, or null.
 */
async function quoteTemplates(): Promise<Record<string, string> | null> {
	const response = await api.get(`${API}/letters/templates`)
	if (!response.ok()) {
		return null
	}
	const body = await response.json()
	if (body.available !== true) {
		return null
	}
	const bySlug: Record<string, string> = {}
	for (const template of (body.templates ?? []) as Array<Record<string, unknown>>) {
		bySlug[String(template.slug ?? '')] = String(template.id)
	}
	return bySlug
}

/**
 * Write settings through the admin settings API.
 *
 * @param data The keys to write.
 */
async function putSettings(data: Record<string, string>): Promise<void> {
	const response = await api.put(`${API}/settings`, { data })
	expect(response.ok(), `saving the settings: ${response.status()} ${(await response.text()).slice(0, 300)}`).toBeTruthy()
}

/**
 * Send the lead's quote with a template and return the PDF's text, one string per page.
 *
 * @param leadId The lead.
 * @param templateId The filinq template.
 * @return The quote number and the text of each page.
 */
async function sendAndRead(leadId: string, templateId: string): Promise<{ number: string; pages: string[] }> {
	const response = await api.post(`${API}/leads/${leadId}/quotes`, { data: { templateId } })
	expect(response.ok(), `sending the quote: ${response.status()} ${(await response.text()).slice(0, 400)}`).toBeTruthy()
	const sent = await response.json()
	expect(String(sent.path ?? ''), 'the quote is filed in Files').toMatch(/\.pdf$/)
	if (sent.contactMomentId) {
		made.push({ schema: 'ticket', id: String(sent.contactMomentId) })
	}

	// `path` is the Files path "/<user>/files/<folder>/<name>.pdf".
	const davPath = String(sent.path).replace(/^\/([^/]+)\/files\//, '/$1/')
	const relative = davPath.split('/').map(encodeURIComponent).join('/')
	files.push(relative)
	const pdf = await api.get(`/remote.php/dav/files${relative}`)
	expect(pdf.ok(), `downloading the filed quote: ${pdf.status()}`).toBeTruthy()

	return { number: String(sent.number), pages: await pdfText(await pdf.body()) }
}

/**
 * The text of each page of a PDF, ligatures unfolded and whitespace collapsed.
 *
 * @param data The PDF.
 * @return One string per page.
 */
async function pdfText(data: Buffer): Promise<string[]> {
	const { getDocument } = await import('pdfjs-dist/legacy/build/pdf.mjs')
	const doc = await getDocument({ data: new Uint8Array(data), isEvalSupported: false, useSystemFonts: false }).promise
	const pages: string[] = []
	for (let index = 1; index <= doc.numPages; index++) {
		const content = await (await doc.getPage(index)).getTextContent()
		const text = content.items.map((item) => ('str' in item ? item.str : '')).join(' ')
		pages.push(text.normalize('NFKC').replace(/\s+/g, ' '))
	}
	await doc.destroy()
	return pages
}

test.describe('the quote PDF follows board DocOfferte', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		if (savedSettings !== null) {
			await api.put(`${API}/settings`, { data: savedSettings })
		}
		for (const file of files) {
			await api.delete(`/remote.php/dav/files${file}`)
		}
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a sent quote prints the board\'s quote, instalments and sender, and no IBAN label without an IBAN', async () => {
		test.setTimeout(240_000)
		const templates = await quoteTemplates()
		test.skip(templates === null, 'filinq is not available on this instance')
		const templateId = templates?.['quote-default'] ?? ''
		expect(templateId, 'pipelinq installed its quote-default template in filinq').not.toBe('')

		const settings = await api.get(`${API}/settings`)
		expect(settings.ok(), `reading the settings: ${settings.status()}`).toBeTruthy()
		const config = ((await settings.json()).config ?? {}) as Record<string, unknown>
		savedSettings = Object.fromEntries(Object.keys(SENDER).map((key) => [key, String(config[key] ?? '')]))
		await putSettings(SENDER)

		const clientId = await create('client', { name: `E2E Quote PDF ${RUN}`, type: 'person', contactsUid: `e2e-quote-pdf-${RUN}`, email: EMAIL })
		const leadId = await create('lead', { title: `E2E-QPDF-${RUN} Zonnepanelen`, client: clientId, status: 'open', pipeline: await anyPipeline(), assignee: ADMIN.username })
		const lines: Array<[string, number, string, number]> = [
			['Zonnepaneel 430 Wp', 12, 'piece', 215],
			['Omvormer 5 kW', 1, 'piece', 1150],
			['Montage per paneel', 12, 'piece', 85],
		]
		for (const [name, quantity, unit, unitPrice] of lines) {
			const productId = await create('product', { name: `${name} ${RUN}`, type: 'product', status: 'active', unit, unitPrice })
			await create('leadProduct', { lead: leadId, product: productId, name: `${name} ${RUN}`, quantity, unit, unitPrice, vatRate: 0 })
		}
		await create('salesQuote', {
			title: `Zonnepanelen ${RUN}`,
			lead: leadId,
			client: clientId,
			status: 'draft',
			version: 2,
			assignee: ADMIN.username,
			paymentTerm: '30% bij opdracht, 70% na oplevering',
			currency: 'EUR',
		})

		const { number, pages } = await sendAndRead(leadId, templateId)
		expect(pages.length, 'the quote is two pages, as board DocOfferte').toBe(2)
		const first = pages[0]
		expect(first).toContain(number)
		expect(first).toContain(`Zonnepanelen ${RUN}`)
		expect(first, 'the open salesQuote\'s version').toMatch(/VERSION 2\b/)
		for (const [name] of lines) {
			expect(first).toContain(`${name} ${RUN}`)
		}
		expect(first).toContain('€ 2,580.00')
		expect(first).toContain('€ 1,150.00')
		expect(first).toContain('€ 1,020.00')
		expect(first).toMatch(/Subtotal\s+€ 4,750\.00/)
		expect(first).toMatch(/VAT 0%\s+€ 0\.00/)
		expect(first).toMatch(/Total\s+€ 4,750\.00/)
		expect(first, 'the payment term is printed as two instalments').toMatch(/€ 1,425\.00.*€ 3,325\.00/)
		expect(first).toContain(`E2E Installaties ${RUN} B.V.`)
		expect(first).toContain('12345678')
		expect(first).toContain('NL123456789B01')
		expect(first).toContain('IBAN NL91 ABNA 0417 1643 00')
		expect(first).toMatch(/page 1 of 2/)
		expect(pages[1]).toMatch(/page 2 of 2/)
		expect(pages[1]).toContain(number)

		await putSettings({ receipt_company_iban: '' })
		const withoutIban = await sendAndRead(leadId, templateId)
		expect(withoutIban.number).not.toBe(number)
		expect(withoutIban.pages.join(' '), 'an empty IBAN leaves no IBAN label').not.toContain('IBAN')
		expect(withoutIban.pages[0]).toContain('NL123456789B01')
	})
})
