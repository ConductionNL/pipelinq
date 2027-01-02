/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote pdf Versturen makes carries what board DocOfferte prints
 * (quote-pdf-follows-the-board task 4.2): the quote's title, version and
 * adviser from the lead's open salesQuote, the lines with their descriptions,
 * subtotal, VAT and total, the payment term as instalments, and the sender's
 * KVK, VAT number and IBAN in the footer, with no IBAN label when no IBAN is set.
 *
 *   @e2e product-catalog-quoting::thirty-seventy
 *   @e2e product-catalog-quoting::footer-from-the-settings
 *   @e2e product-catalog-quoting::no-iban-no-label
 *   @e2e product-catalog-quoting::a-term-in-words-stays-words
 *
 * The run seeds through the API a client, a lead with two lines and a draft
 * salesQuote on it, and sets the organisation details. The quote is then sent
 * from the lead page (Send quote, pipelinq's default template `quote-default`
 * installed by InstallDefaultQuoteTemplate, Send quote) and the pdf filinq
 * filed, named in the dialog's result, is read back over WebDAV.
 *
 * The pdf's text is read with poppler's `pdftotext`; without it, or without
 * filinq and the template, the test skips rather than pass. It needs a mail
 * transport that accepts the send (`mail_smtpmode` null is enough). The
 * organisation settings it changes are put back and the objects removed.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-a-payment-term-in-percentages-is-printed-as-instalments-req-qpdf-002
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administrations-settings-req-qpdf-003
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { resolveBaseUrl } from './base-url.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const API = '/index.php/apps/pipelinq/api'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
// Sent on every request: Nextcloud answers a 401 without a Basic challenge, so httpCredentials alone never logs in.
const HEADERS = {
	'OCS-APIRequest': 'true',
	Accept: 'application/json',
	Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
}
const EMAIL = `e2e-quote-pdf-${RUN}@example.org`
const SENDER = {
	receipt_company_name: `E2E Installatie ${RUN} B.V.`,
	receipt_company_kvk: '90614233',
	receipt_company_vat: 'NL000000000B01',
	receipt_company_iban: 'NL91 ABNA 0417 1643 00',
}

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []
let previous: Record<string, string> = {}

/**
 * Whether poppler's pdftotext is on this machine.
 *
 * @return True when it runs.
 */
function hasPdftotext(): boolean {
	try {
		execFileSync('pdftotext', ['-v'], { stdio: 'ignore' })
		return true
	} catch {
		return false
	}
}

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * Pipelinq's default quote template, or null when filinq or the template is missing.
 *
 * @return The template's id and name.
 */
async function defaultTemplate(): Promise<{ id: string; name: string } | null> {
	const response = await api.get(`${API}/letters/templates`)
	if (!response.ok()) {
		return null
	}
	const body = await response.json()
	const template = (body.templates ?? []).find(
		(row: { slug?: string }) => row.slug === 'quote-default',
	)
	return body.available === true && template
		? { id: String(template.id), name: String(template.name) }
		: null
}

/**
 * Write organisation settings through the admin settings API.
 *
 * @param values The settings.
 */
async function setSettings(values: Record<string, string>): Promise<void> {
	const response = await api.put(`${API}/settings`, { data: values })
	expect(
		response.ok(),
		`saving the settings: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

/**
 * Send the quote from the lead page and return the text of the pdf filinq filed.
 *
 * @param page The page.
 * @param leadId The lead.
 * @param templateName The template to pick in the dialog.
 * @return The quote number and the pdf's text.
 */
async function sendAndRead(
	page: Page,
	leadId: string,
	templateName: string,
): Promise<{ number: string; text: string }> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Send quote')
	await expect(page.getByTestId('quote-modal')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('quote-recipient')).toContainText(EMAIL)
	const select = page.getByTestId('quote-template')
	await expect(select).toBeVisible()
	if (!((await select.textContent()) ?? '').includes(templateName)) {
		await select.locator('.vs__dropdown-toggle').click()
		await page
			.getByRole('option', { name: templateName, exact: true })
			.first()
			.click()
	}
	await page.getByTestId('quote-send').click()

	const result = page.getByTestId('quote-result')
	await expect(result).toBeVisible({ timeout: 90_000 })
	const shown = (await result.textContent()) ?? ''
	const number = shown.match(/Quote (\S+) was sent/)?.[1] ?? ''
	expect(number, 'the result names the quote number').not.toBe('')
	const path = shown.match(/A copy is filed at (.+\.pdf)\./)?.[1]?.trim() ?? ''
	expect(path, 'the result names the filed copy').toMatch(/\.pdf$/)
	await page.getByTestId('cn-dialog-close').click()

	const davPath = path.replace(/^\/([^/]+)\/files\//, '/remote.php/dav/files/$1/')
	const file = await api.get(davPath.split('/').map(encodeURIComponent).join('/'))
	expect(file.ok(), `reading the filed pdf: ${file.status()}`).toBeTruthy()

	const dir = mkdtempSync(join(tmpdir(), 'quote-pdf-'))
	const pdf = join(dir, 'quote.pdf')
	writeFileSync(pdf, await file.body())
	const pages = execFileSync('pdfinfo', [pdf])
		.toString()
		.match(/Pages:\s+(\d+)/)?.[1]
	expect(pages, 'the quote has two pages').toBe('2')
	const moments = await api.get(`${OR}/ticket`, {
		params: { lead: leadId, channel: 'quote', _limit: '20' },
	})
	for (const row of ((await moments.json()).results ?? []) as Array<
		Record<string, unknown>
	>) {
		if (row.title === `Quote ${number}`) {
			made.push({
				schema: 'ticket',
				id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
			})
		}
	}

	return {
		number,
		text: execFileSync('pdftotext', ['-layout', pdf, '-']).toString(),
	}
}

test.describe('the quote pdf follows board DocOfferte', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			extraHTTPHeaders: HEADERS,
		})
		const settings = await api.get(`${API}/settings`)
		const config = settings.ok() ? ((await settings.json()).config ?? {}) : {}
		previous = Object.fromEntries(
			Object.keys(SENDER).map((key) => [key, String(config[key] ?? '')]),
		)
	})

	test.afterAll(async () => {
		await api.put(`${API}/settings`, { data: previous })
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('the pdf carries the quote, its instalments and the sender; no IBAN, no label', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		test.skip(
			!hasPdftotext(),
			'poppler pdftotext is not installed on this machine',
		)
		const template = await defaultTemplate()
		test.skip(
			template === null,
			"filinq or pipelinq's quote-default template is not on this instance",
		)

		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		const clientId = await create('client', {
			name: `E2E Quote pdf ${RUN}`,
			type: 'person',
			contactsUid: `e2e-quote-pdf-${RUN}`,
			email: EMAIL,
		})
		const leadId = await create('lead', {
			title: `E2E-QPDF-${RUN}`,
			client: clientId,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			assignee: ADMIN.username,
		})
		const panelId = await create('product', {
			name: `E2E paneel ${RUN}`,
			type: 'product',
			status: 'active',
			unit: 'piece',
			unitPrice: 215,
		})
		const inverterId = await create('product', {
			name: `E2E omvormer ${RUN}`,
			type: 'product',
			status: 'active',
			unit: 'piece',
			unitPrice: 1150,
		})
		await create('leadProduct', {
			lead: leadId,
			product: panelId,
			name: `E2E paneel ${RUN}`,
			notes: 'zwart paneel',
			quantity: 12,
			unit: 'piece',
			unitPrice: 215,
			vatRate: 0,
		})
		await create('leadProduct', {
			lead: leadId,
			product: inverterId,
			name: `E2E omvormer ${RUN}`,
			quantity: 1,
			unit: 'piece',
			unitPrice: 1150,
			vatRate: 0,
		})
		const quoteId = await create('salesQuote', {
			title: `twaalf panelen ${RUN}`,
			lead: leadId,
			client: clientId,
			status: 'draft',
			version: 2,
			assignee: ADMIN.username,
			paymentTerm: '30% bij opdracht, 70% na oplevering',
		})

		await setSettings(SENDER)
		const { number, text } = await sendAndRead(
			page,
			leadId,
			String(template?.name),
		)

		expect(text).toContain(number)
		expect(text).toContain(`Quote: twaalf panelen ${RUN}`)
		expect(text).toMatch(/VERSION\s[\s\S]*?\b2\b/)
		expect(text).toContain(`E2E paneel ${RUN}`)
		expect(text).toContain('zwart paneel')
		expect(text).toContain('2,580.00')
		expect(text).toContain('Subtotal')
		expect(text).toContain('VAT 0%')
		expect(text).toMatch(/Total\s+€ 3,730\.00/)
		expect(text).toContain('30% BIJ OPDRACHT')
		expect(text).toContain('1,119.00')
		expect(text).toContain('70% NA OPLEVERING')
		expect(text).toContain('2,611.00')
		expect(text).toContain('Chamber of Commerce 90614233')
		expect(text).toContain('VAT NL000000000B01')
		expect(text).toContain('IBAN NL91 ABNA 0417 1643 00')
		expect(text).toContain('page 2 of 2')

		await setSettings({ receipt_company_iban: '' })
		const withoutIban = await sendAndRead(page, leadId, String(template?.name))
		expect(withoutIban.text).toContain('Chamber of Commerce 90614233')
		expect(withoutIban.text).not.toContain('IBAN')

		const term = await api.patch(`${OR}/salesQuote/${quoteId}`, {
			data: { paymentTerm: 'binnen 14 dagen na oplevering' },
		})
		expect(term.ok(), `changing the payment term: ${term.status()}`).toBeTruthy()
		const inWords = await sendAndRead(page, leadId, String(template?.name))
		expect(inWords.text.replace(/\s+/g, ' ').toLowerCase()).toContain(
			'binnen 14 dagen na oplevering',
		)
		expect(inWords.text).not.toContain('BIJ OPDRACHT')
		expect(inWords.text).not.toContain('1,119.00')
		expect(inWords.text).not.toContain('2,611.00')
		expect(inWords.text).toMatch(/Total\s+€ 3,730\.00/)
	})

	test('an IBAN that fails the mod-97 check is refused and the stored one stays', async () => {
		await setSettings({ receipt_company_iban: SENDER.receipt_company_iban })
		const refused = await api.put(`${API}/settings`, {
			data: { receipt_company_iban: 'NL92 ABNA 0417 1643 00' },
		})
		expect(refused.status()).toBe(400)
		expect((await refused.json()).error).toContain('This IBAN is not valid')

		const settings = await api.get(`${API}/settings`)
		expect((await settings.json()).config.receipt_company_iban).toBe(
			SENDER.receipt_company_iban,
		)
	})
})
