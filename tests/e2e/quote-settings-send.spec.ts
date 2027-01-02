/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Quotes settings (admin page, General, board PqAdmin Offertes) reach the
 * next quote that is sent from a lead: its number, how long it holds (the
 * send dialog proposes the date), the VAT rate of a line without a rate or a
 * product, and the folder the PDF is filed in. With nothing stored the
 * defaults keep today's quotes.
 *
 *   @e2e product-catalog-quoting::the-defaults-keep-todays-quotes
 *   @e2e product-catalog-quoting::the-admins-settings-apply-to-the-next-quote
 *
 * The run seeds through the API a client and a contact with an email address,
 * a lead on them and one line whose product and line carry no VAT rate. The
 * settings are saved on the admin page; the quote is sent from the lead page
 * and the PDF named in the dialog's result is read back over WebDAV and read
 * with poppler's `pdftotext` (the test skips without it, or without filinq and
 * pipelinq's quote template). The counter is set to 141 for this year through
 * the provisioning API so the number is known. Every app value the run
 * touches is put back and the objects are removed.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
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
const ADMIN_PAGE = '/index.php/settings/admin/pipelinq#general'
const CONFIG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/pipelinq'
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
const KEYS = [
	'quote_number_counter',
	'quote_number_counter_year',
	'quote_number_format',
	'quote_valid_days',
	'quote_default_vat_class',
	'quote_pdf_folder',
] as const
const YEAR = new Date().getFullYear()
const EMAIL = `e2e-quote-settings-${RUN}@example.org`

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []
const previous: Record<string, string | null> = {}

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
 * Whether filinq is there with pipelinq's default quote template.
 *
 * @return True when a quote can be rendered.
 */
async function quotesAvailable(): Promise<boolean> {
	const response = await api.get(`${API}/letters/templates`)
	if (!response.ok()) {
		return false
	}
	const body = await response.json()
	return (
		body.available === true
		&& (body.templates ?? []).some(
			(row: { slug?: string }) => row.slug === 'quote-default',
		)
	)
}

/**
 * Read one pipelinq app value.
 *
 * @param key The key.
 * @return The value, or null when none is stored.
 */
async function readValue(key: string): Promise<string | null> {
	const response = await api.get(`${CONFIG}/${key}?format=json`)
	if (!response.ok()) {
		return null
	}
	const value = (await response.json())?.ocs?.data?.data
	return typeof value === 'string' && value !== '' ? value : null
}

/**
 * Write one pipelinq app value, or delete it for null.
 *
 * @param key The key.
 * @param value The value.
 */
async function writeValue(key: string, value: string | null): Promise<void> {
	const response =
		value === null
			? await api.delete(`${CONFIG}/${key}`)
			: await api.post(`${CONFIG}/${key}`, { form: { value } })
	expect(response.ok(), `${key} could be written`).toBe(true)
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
 * A lead with a client and contact that have EMAIL, and one line of EUR 1.000
 * whose product and line carry no VAT rate or class.
 *
 * @param label Tells this test's objects apart.
 * @return The lead id.
 */
async function leadWithUnratedLine(label: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	const clientId = await create('client', {
		name: `E2E Quote settings ${label} ${RUN}`,
		type: 'organization',
		contactsUid: `e2e-qset-${RUN}-${label}`,
		email: EMAIL,
	})
	const contactId = await create('contact', {
		name: `E2E Quote settings contact ${label} ${RUN}`,
		email: EMAIL,
		client: clientId,
		contactsUid: `e2e-qset-${RUN}-${label}-c`,
	})
	const leadId = await create('lead', {
		title: `E2E-QSET-${RUN} ${label}`,
		client: clientId,
		contact: contactId,
		status: 'open',
		pipeline: String(pipeline.id ?? pipeline['@self']?.id),
	})
	const productId = await create('product', {
		name: `E2E maatwerk ${label} ${RUN}`,
		type: 'service',
		status: 'active',
		unit: 'piece',
		unitPrice: 1000,
	})
	await create('leadProduct', {
		lead: leadId,
		product: productId,
		name: `E2E maatwerk ${label} ${RUN}`,
		quantity: 1,
		unit: 'piece',
		unitPrice: 1000,
	})
	return leadId
}

/**
 * Today plus some days, as the date input holds it (yyyy-mm-dd, local).
 *
 * @param days The days to add.
 * @return The date.
 */
function inDays(days: number): string {
	const now = new Date()
	const date = new Date(now.getFullYear(), now.getMonth(), now.getDate() + days)
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/**
 * Open the lead's Send quote dialog, check the proposed date, send, and read the filed pdf.
 *
 * @param page The page.
 * @param leadId The lead.
 * @param validUntil The date the dialog must propose.
 * @return The number, the path of the filed copy and the pdf's text.
 */
async function sendFromLead(
	page: Page,
	leadId: string,
	validUntil: string,
): Promise<{ number: string; path: string; text: string }> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Send quote')
	await expect(page.getByTestId('quote-modal')).toBeVisible({ timeout: 30_000 })
	await expect(page.getByTestId('quote-recipient')).toContainText(EMAIL)
	await expect(page.locator('#quote-modal-valid-until')).toHaveValue(validUntil)
	if (await page.getByTestId('quote-send').isDisabled()) {
		await page
			.getByTestId('quote-template')
			.locator('.vs__dropdown-toggle')
			.click()
		await page
			.getByRole('option', { name: /^quote$/i })
			.first()
			.click()
	}
	await page.getByTestId('quote-send').click()

	const result = page.getByTestId('quote-result')
	await expect(result).toBeVisible({ timeout: 90_000 })
	const shown = (await result.textContent()) ?? ''
	const number = shown.match(/Quote (\S+) was sent/)?.[1] ?? ''
	const path = shown.match(/A copy is filed at (.+\.pdf)\./)?.[1]?.trim() ?? ''
	expect(path, 'the result names the filed copy').toMatch(/\.pdf$/)

	const moments = await api.get(`${OR}/ticket`, {
		params: { lead: leadId, channel: 'quote', _limit: '20' },
	})
	for (const row of ((await moments.json()).results ?? []) as Array<
		Record<string, unknown>
	>) {
		made.push({
			schema: 'ticket',
			id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
		})
	}

	const davPath = path.replace(/^\/([^/]+)\/files\//, '/remote.php/dav/files/$1/')
	const file = await api.get(davPath.split('/').map(encodeURIComponent).join('/'))
	expect(file.ok(), `reading the filed pdf: ${file.status()}`).toBeTruthy()
	const pdf = join(mkdtempSync(join(tmpdir(), 'quote-settings-')), 'quote.pdf')
	writeFileSync(pdf, await file.body())
	return {
		number,
		path,
		text: execFileSync('pdftotext', ['-layout', pdf, '-']).toString(),
	}
}

test.describe('the quote settings reach the next quote sent', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			extraHTTPHeaders: HEADERS,
		})
		for (const key of KEYS) {
			previous[key] = await readValue(key)
		}
	})

	test.afterAll(async () => {
		for (const key of KEYS) {
			await writeValue(key, previous[key] ?? null)
		}
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test.beforeEach(async () => {
		test.skip(
			!hasPdftotext(),
			'poppler pdftotext is not installed on this machine',
		)
		test.skip(
			!(await quotesAvailable()),
			"filinq or pipelinq's quote-default template is not on this instance",
		)
		for (const key of [
			'quote_number_format',
			'quote_valid_days',
			'quote_default_vat_class',
			'quote_pdf_folder',
		]) {
			await writeValue(key, null)
		}
	})

	test('with nothing stored a quote is numbered OFF-year-0000, holds thirty days, is taxed high and filed by filinq', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const leadId = await leadWithUnratedLine('defaults')

		const { number, path, text } = await sendFromLead(page, leadId, inDays(30))

		expect(number).toMatch(new RegExp(`^OFF-${YEAR}-\\d{4}$`))
		expect(text).toContain(number)
		expect(text).toContain('VAT 21%')
		expect(text).toMatch(/Total\s+€ 1,210\.00/)
		expect(path, 'filinq files it in its own folder').not.toContain('/Pipelinq/')
	})

	test('the format, days, VAT rate and folder saved on the admin page apply to the next quote', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const leadId = await leadWithUnratedLine('admin')
		await writeValue('quote_number_counter_year', String(YEAR))
		await writeValue('quote_number_counter', '141')

		await page.goto(ADMIN_PAGE)
		const format = page.getByTestId('quote-settings-format')
		await expect(format).toBeVisible({ timeout: 60_000 })
		await format.scrollIntoViewIfNeeded()
		await format.fill('Q-{jaar}-{volgnummer:6}')
		await page.getByTestId('quote-settings-days').fill('14')
		await page
			.getByTestId('quote-settings-vat')
			.locator('.vs__dropdown-toggle')
			.click()
		await page.getByRole('option', { name: '9%', exact: true }).click()
		await page
			.getByTestId('quote-settings-folder')
			.fill('/Pipelinq/Offertes/{jaar}')
		await page.getByTestId('quote-settings-save').click()
		await expect
			.poll(() => readValue('quote_number_format'), { timeout: 15_000 })
			.toBe('Q-{jaar}-{volgnummer:6}')
		expect(await readValue('quote_valid_days')).toBe('14')
		expect(await readValue('quote_default_vat_class')).toBe('low')
		expect(await readValue('quote_pdf_folder')).toBe('/Pipelinq/Offertes/{jaar}')

		const { number, path, text } = await sendFromLead(page, leadId, inDays(14))

		expect(number).toBe(`Q-${YEAR}-000142`)
		expect(text).toContain(number)
		expect(text).toContain('VAT 9%')
		expect(text).toMatch(/Total\s+€ 1,090\.00/)
		expect(path).toContain(`/files/Pipelinq/Offertes/${YEAR}/`)
	})
})
