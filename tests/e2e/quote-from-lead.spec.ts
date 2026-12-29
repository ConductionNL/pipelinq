/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A quote is sent from a lead's lines and logged as an outbound contact
 * moment that names the copy filed in Files (products-quote-from-lead task 7).
 *
 *   @e2e product-catalog-quoting::send-to-the-contact
 *   @e2e product-catalog-quoting::no-recipient
 *   @e2e product-catalog-quoting::second-send
 *
 * The run seeds, through OpenRegister's object API, a client and a contact
 * with an email address, a lead on them, two products and two lines on the
 * lead. The lines are written through the API because the lead form's line
 * picker (`lead.lines.addFrom`) copies the product's price and cannot be told
 * apart from a typed row here; the send itself goes through the page: the
 * lead's "Send quote" header action, the template, the valid-until date and
 * the recipient line, then Send quote.
 *
 * Quotes are rendered by filinq. Without filinq, or without a quote template
 * in the pipelinq namespace, `GET /api/letters/templates` answers
 * `available: false` or no templates and the test skips rather than pass.
 *
 * It needs an instance with filinq, a quote template and a mail transport.
 * With MAILPIT_URL set the mail itself is read back: it goes to the contact
 * and carries the PDF. Everything it made is removed afterwards.
 *
 * Second send: after a quantity changes the quote is sent again from the
 * page; it gets a new number and a new PDF, and the first PDF in Files is
 * byte for byte what it was.
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-sent-quote-does-not-change-afterwards-req-qslice-004
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { createHash } from 'node:crypto'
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
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const EMAIL = `e2e-quote-${RUN}@example.org`

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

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
 * Whether filinq is there with at least one quote template.
 *
 * @return True when a quote can be rendered.
 */
async function quotesAvailable(): Promise<boolean> {
	const response = await api.get(`${API}/letters/templates`)
	if (!response.ok()) {
		return false
	}
	const body = await response.json()
	const templates = body.templates ?? body.results ?? body.data ?? []
	return (
		body.available === true && Array.isArray(templates) && templates.length > 0
	)
}

/**
 * Open the lead and its Send quote dialog.
 *
 * @param page The page.
 * @param leadId The lead.
 */
async function openSendQuote(page: Page, leadId: string): Promise<void> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await clickHeaderAction(page, 'Send quote')
	await expect(page.getByTestId('quote-modal')).toBeVisible({ timeout: 30_000 })
}

/**
 * Send the quote from the open dialog and read the result.
 *
 * @param page The page with the Send quote dialog open.
 * @return The quote number and the path of the filed copy.
 */
async function sendFromDialog(
	page: Page,
): Promise<{ number: string; path: string }> {
	await expect(page.getByTestId('quote-recipient')).toContainText(EMAIL)
	await expect(page.getByTestId('quote-template')).toBeVisible()
	// The dialog picks the template itself only when there is one. With
	// several (the Zuiddrecht set ships a quote and a letter template) the
	// agent chooses: take the quote, else the first.
	if (await page.getByTestId('quote-send').isDisabled()) {
		await page
			.getByTestId('quote-template')
			.locator('.vs__dropdown-toggle')
			.click()
		const quote = page.getByRole('option', { name: /offerte|quote/i }).first()
		await (
			(await quote.count()) ? quote : page.getByRole('option').first()
		).click()
	}
	await page.getByTestId('quote-send').click()

	const result = page.getByTestId('quote-result')
	await expect(result).toBeVisible({ timeout: 90_000 })
	await expect(result).toContainText(EMAIL)
	const text = (await result.textContent()) ?? ''
	const number = text.match(/Quote (\S+) was sent/)?.[1] ?? ''
	expect(number, 'the result names the quote number').not.toBe('')
	await expect(result).toContainText('A copy is filed at')
	const path = text.match(/A copy is filed at (.+\.pdf)\./)?.[1]?.trim() ?? ''
	expect(path, 'the result names the filed pdf').not.toBe('')
	return { number, path }
}

/**
 * The bytes of a filed copy, read back over WebDAV and hashed.
 *
 * @param path The filed copy as the send names it, `/<user>/files/...`.
 * @return The sha256 of the file.
 */
async function fileHash(path: string): Promise<string> {
	const dav = path.replace(/^\/([^/]+)\/files\//, '/remote.php/dav/files/$1/')
	const file = await api.get(dav.split('/').map(encodeURIComponent).join('/'))
	expect(file.ok(), `reading ${path}: ${file.status()}`).toBeTruthy()
	return createHash('sha256')
		.update(await file.body())
		.digest('hex')
}

/**
 * Seed a client and contact with EMAIL, a lead on them and two lines.
 *
 * @param label Tells this test's objects apart.
 * @return The lead id and the id of its first line.
 */
async function leadWithTwoLines(
	label: string,
): Promise<{ leadId: string; lineId: string }> {
	const clientId = await create('client', {
		name: `E2E Quote client ${label} ${RUN}`,
		type: 'organization',
		contactsUid: `e2e-quote-${RUN}-${label}-mail`,
		email: EMAIL,
	})
	const contactId = await create('contact', {
		name: `E2E Quote contact ${label} ${RUN}`,
		email: EMAIL,
		client: clientId,
		contactsUid: `e2e-quote-${RUN}-${label}-contact`,
	})
	const leadId = await create('lead', {
		title: `E2E-QTE-${RUN} Nieuw kantoor ${label}`,
		client: clientId,
		contact: contactId,
		status: 'open',
		pipeline: await anyPipeline(),
	})
	const adviceId = await create('product', {
		name: `E2E Advies ${label} ${RUN}`,
		type: 'service',
		status: 'active',
		unit: 'hour',
		unitPrice: 100,
	})
	const deskId = await create('product', {
		name: `E2E Bureau ${label} ${RUN}`,
		type: 'product',
		status: 'active',
		unit: 'piece',
		unitPrice: 500,
	})
	const lineId = await create('leadProduct', {
		lead: leadId,
		product: adviceId,
		name: `E2E Advies ${label} ${RUN}`,
		quantity: 10,
		unit: 'hour',
		unitPrice: 100,
	})
	await create('leadProduct', {
		lead: leadId,
		product: deskId,
		name: `E2E Bureau ${label} ${RUN}`,
		quantity: 1,
		unit: 'piece',
		unitPrice: 500,
	})
	return { leadId, lineId }
}

test.describe('a quote sent from a lead', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('two lines are sent as a quote and logged with the filed copy', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		test.skip(
			!(await quotesAvailable()),
			'filinq or a quote template is not available on this instance',
		)

		const { leadId } = await leadWithTwoLines('send')

		await openSendQuote(page, leadId)
		const { number, path } = await sendFromDialog(page)

		const mailpit = (process.env.MAILPIT_URL ?? '').replace(/\/+$/, '')
		if (mailpit !== '') {
			const search = await api.get(`${mailpit}/api/v1/search`, {
				params: { query: `to:"${EMAIL}"` },
			})
			expect(
				search.ok(),
				`searching the mail: ${search.status()}`,
			).toBeTruthy()
			const found = ((await search.json()).messages ?? []) as Array<{
				ID: string
			}>
			expect(found.length, `a mail to ${EMAIL}`).toBeGreaterThan(0)
			const mail = await (
				await api.get(`${mailpit}/api/v1/message/${found[0].ID}`)
			).json()
			expect(String(mail.Subject)).toContain(number)
			const attached = (mail.Attachments ?? []) as Array<{
				FileName: string
				ContentType: string
			}>
			expect(
				attached.map((a) => a.FileName),
				'the quote pdf is attached',
			).toContain(path.split('/').pop())
			expect(
				attached.find((a) => a.FileName === path.split('/').pop())
					?.ContentType,
			).toBe('application/pdf')
		}

		const moments = await api.get(`${OR}/ticket`, {
			params: { lead: leadId, channel: 'quote', _limit: '10' },
		})
		expect(
			moments.ok(),
			`reading the contact moments: ${moments.status()}`,
		).toBeTruthy()
		const rows = ((await moments.json()).results ?? []) as Array<
			Record<string, unknown>
		>
		const moment = rows.find((row) => row.title === `Quote ${number}`)
		expect(
			moment,
			`an outbound contact moment "Quote ${number}" on the lead`,
		).toBeTruthy()
		expect(moment?.direction).toBe('outbound')
		expect(String(moment?.description ?? '')).toContain('A copy is filed at')
		made.push({
			schema: 'ticket',
			id: String(
				moment?.id ?? (moment?.['@self'] as Record<string, unknown>)?.id,
			),
		})

		await page.getByTestId('cn-dialog-close').click()
		await page.reload()
		await expect(page.getByText(`Quote ${number}`).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	test('a second send after a change makes a new quote and leaves the first pdf as it was', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		test.skip(
			!(await quotesAvailable()),
			'filinq or a quote template is not available on this instance',
		)

		const { leadId, lineId } = await leadWithTwoLines('again')

		await openSendQuote(page, leadId)
		const first = await sendFromDialog(page)
		const firstHash = await fileHash(first.path)

		const changed = await api.patch(`${OR}/leadProduct/${lineId}`, {
			data: { quantity: 12 },
		})
		expect(
			changed.ok(),
			`changing the quantity: ${changed.status()} ${(await changed.text()).slice(0, 300)}`,
		).toBeTruthy()

		await page.reload()
		await expect(page.getByText(`Quote ${first.number}`).first()).toBeVisible({
			timeout: 30_000,
		})
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await clickHeaderAction(page, 'Send quote')
		await expect(page.getByTestId('quote-modal')).toBeVisible({
			timeout: 30_000,
		})
		const second = await sendFromDialog(page)

		expect(second.number, 'the second send gets its own number').not.toBe(
			first.number,
		)
		expect(second.path, 'the second send files its own pdf').not.toBe(first.path)
		expect(await fileHash(first.path), `${first.path} is unchanged`).toBe(
			firstHash,
		)
		expect(await fileHash(second.path)).not.toBe(firstHash)

		const moments = await api.get(`${OR}/ticket`, {
			params: { lead: leadId, channel: 'quote', _limit: '10' },
		})
		const rows = ((await moments.json()).results ?? []) as Array<
			Record<string, unknown>
		>
		expect(rows.map((row) => row.title)).toEqual(
			expect.arrayContaining([
				`Quote ${first.number}`,
				`Quote ${second.number}`,
			]),
		)
		for (const row of rows) {
			made.push({
				schema: 'ticket',
				id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
			})
		}
	})

	test('a lead without an email address to send to sends nothing', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		test.skip(
			!(await quotesAvailable()),
			'filinq or a quote template is not available on this instance',
		)

		const clientId = await create('client', {
			name: `E2E Quote no mail ${RUN}`,
			type: 'organization',
			contactsUid: `e2e-quote-${RUN}-nomail`,
		})
		const leadId = await create('lead', {
			title: `E2E-QTE-${RUN} no recipient`,
			client: clientId,
			status: 'open',
			pipeline: await anyPipeline(),
		})

		await openSendQuote(page, leadId)
		await expect(page.getByTestId('quote-no-recipient')).toBeVisible()
		await expect(page.getByTestId('quote-send')).toBeDisabled()

		const moments = await api.get(`${OR}/ticket`, {
			params: { lead: leadId, channel: 'quote', _limit: '10' },
		})
		expect(moments.ok()).toBeTruthy()
		expect(((await moments.json()).results ?? []).length).toBe(0)
	})
})
