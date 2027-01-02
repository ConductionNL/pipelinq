/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quote page as a whole and a discounted line on it: a quote with a
 * client, a contact and lines opens with its number, title, status badge,
 * client and contact in the header block, its lines and totals, its history,
 * the actions its status allows and a way back to its lead; a line of 15.000
 * at 10% discount reads 13.500,00 with its discount and its unit price.
 *
 *   @e2e product-catalog-quoting::quote-detail-view
 *   @e2e product-catalog-quoting::line-item-discount-calculation
 *
 * The client, contact, lead and quote are made through OpenRegister's object
 * API and removed afterwards; the discounted line is added on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-list-and-overview-views-enterprise
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * The id of an object as OpenRegister returns it.
 *
 * @param row The object.
 * @return Its id.
 */
function idOf(row: Record<string, unknown>): string {
	return String(
		row.id ?? (row['@self'] as Record<string, unknown>)?.id ?? row.uuid,
	)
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
	const id = idOf(await response.json())
	made.push({ schema, id })
	return id
}

/**
 * A lead on the instance's first pipeline.
 *
 * @param title The lead's title.
 * @return The lead's id.
 */
async function createLead(title: string): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	return create('lead', { title, status: 'open', pipeline: idOf(pipeline) })
}

/**
 * Open the quote page and wait for its Lines list.
 *
 * @param page The page.
 * @param quoteId The quote.
 * @return The Lines section.
 */
async function openQuote(page: Page, quoteId: string): Promise<Locator> {
	await gotoAppRoute(page, `/quotes/${quoteId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const main = page.locator('main')
	await expect(main.getByRole('heading', { name: 'Lines' })).toBeVisible({
		timeout: 60_000,
	})
	return main
}

/**
 * The quote page reads the quote in a status: the pill in the header and the
 * Status list's "you are here".
 *
 * @param main The page's main area.
 * @param label The status as the page names it.
 */
async function expectStatus(main: Locator, label: string): Promise<void> {
	await expect(
		main
			.locator('.cn-detail-page__header, header, [class*="header"]')
			.getByText(label, { exact: true })
			.first(),
	).toBeVisible({ timeout: 30_000 })
	const status = main.getByRole('list', { name: 'Quote status' })
	await expect(
		status
			.getByRole('listitem')
			.filter({ hasText: label })
			.filter({ hasText: 'you are here' }),
	).toBeVisible({ timeout: 30_000 })
}

test.describe('the quote page', () => {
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

	test('a line of 15.000 at 10% discount reads 13.500,00, keeps its unit price and shows the discount', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const leadId = await createLead(`E2E-QDISC-${RUN}`)
		const id = await create('salesQuote', {
			title: `E2E discount ${RUN}`,
			lead: leadId,
			vatRate: 21,
		})
		const main = await openQuote(page, id)

		await main.getByRole('button', { name: 'Add own line' }).click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const description = `Implementatie OpenRegister ${RUN}`
		await dialog
			.getByLabel(/^Description/)
			.first()
			.fill(description)
		await dialog
			.getByLabel(/^Quantity/)
			.first()
			.fill('1')
		await dialog
			.getByLabel(/^Unit price/)
			.first()
			.fill('15000')
		await dialog
			.getByLabel(/^Discount %/)
			.first()
			.fill('10')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const row = main.getByRole('row').filter({ hasText: description })
		await expect(row).toBeVisible({ timeout: 30_000 })
		// Price per unit, Discount %, Line total.
		await expect(
			row.getByRole('cell').filter({ hasText: /15[.,]000[.,]00/ }),
		).toHaveCount(1)
		await expect(
			row.getByRole('cell', { name: '10', exact: true }),
		).toBeVisible()
		await expect(
			row.getByRole('cell').filter({ hasText: /13[.,]500[.,]00/ }),
		).toHaveCount(1)
		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/salesQuote/${id}`)
					return Number((await response.json()).subtotal ?? 0)
				},
				{ timeout: 15_000 },
			)
			.toBe(13500)
		// The line is remembered for the clean-up.
		const lines = await api.get(`${OR}/salesQuoteLine`, {
			params: { quote: id, _limit: '5' },
		})
		for (const line of ((await lines.json()).results ?? []) as Array<
			Record<string, unknown>
		>) {
			made.push({ schema: 'salesQuoteLine', id: idOf(line) })
		}
	})

	test('a quote opens with its header, client and contact, lines, totals, history, actions and the way to its lead', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const clientName = `E2E Detail client ${RUN}`
		const contactName = `E2E Detail contact ${RUN}`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-qdetail-${RUN}`,
		})
		const contactId = await create('contact', {
			name: contactName,
			client: clientId,
			contactsUid: `e2e-qdetail-${RUN}-c`,
		})
		const leadTitle = `E2E-QDETAIL-${RUN}`
		const leadId = await createLead(leadTitle)
		const title = `E2E detail ${RUN}`
		const id = await create('salesQuote', {
			title,
			lead: leadId,
			client: clientId,
			contact: contactId,
			vatRate: 21,
		})
		await create('salesQuoteLine', {
			quote: id,
			kind: 'own',
			description: `Advies ${RUN}`,
			quantity: 2,
			unitPrice: 100,
		})
		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/salesQuote/${id}`)
					return Number((await response.json()).total ?? 0)
				},
				{ timeout: 15_000 },
			)
			.toBe(242)
		const number = String(
			(await (await api.get(`${OR}/salesQuote/${id}`)).json()).number,
		)
		expect(number).toMatch(/^OFF-\d{4}-\d{4}$/)

		const main = await openQuote(page, id)
		// Header: number and title, the status badge.
		const heading = page
			.getByRole('heading', { level: 1 })
			.filter({ hasText: title })
		await expect(heading).toContainText(number)
		await expectStatus(main, 'Draft')
		// Client and contact.
		await expect(main.getByText(clientName).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(main.getByText(contactName).first()).toBeVisible({
			timeout: 30_000,
		})
		// The lines, editable in a draft, and the financial summary.
		await expect(
			main.getByRole('row').filter({ hasText: `Advies ${RUN}` }),
		).toBeVisible()
		await expect(
			main.getByRole('button', { name: 'Add own line' }),
		).toBeVisible()
		for (const [label, amount] of [
			['Total excl. VAT', /200[.,]00/],
			['VAT 21%', /42[.,]00/],
			['Total incl. VAT', /242[.,]00/],
		] as const) {
			const term = main.getByText(label, { exact: true }).first()
			await expect(term).toBeVisible()
			await expect(
				main.getByRole('definition').filter({ hasText: amount }).first(),
			).toBeVisible()
		}
		// The history of the quote, the action its status allows, the way to the lead.
		await expect(main.getByRole('heading', { name: 'History' })).toBeVisible()
		await expect(
			main
				.getByRole('listitem')
				.filter({ has: page.locator('strong', { hasText: /^Created by / }) })
				.first(),
		).toBeVisible()
		await expect(
			page.getByRole('button', { name: 'Send to client' }),
		).toBeVisible()
		await page
			.getByRole('region', { name: 'Client' })
			.getByText('Back to the lead', { exact: true })
			.click()
		await expect(page).toHaveURL(new RegExp(`/leads/${leadId}`), {
			timeout: 30_000,
		})
		await expect(
			page.getByRole('heading', { level: 1 }).filter({ hasText: leadTitle }),
		).toBeVisible({ timeout: 60_000 })
	})
})
