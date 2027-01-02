/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lines of a lead, in the browser: the empty state, a changed quantity, a
 * percentage discount.
 *
 *   @e2e lead-product-link::empty-line-items
 *   @e2e lead-product-link::edit-line-item-quantity
 *   @e2e lead-product-link::apply-percentage-based-discount-to-line-item
 *
 * The product, the leads and the lines are made through the OpenRegister API
 * and removed afterwards; the edits are made with the lead page's row actions.
 *
 * @spec openspec/specs/lead-product-link/spec.md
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
 * The lead's lines as stored, remembered for the clean-up.
 *
 * @param leadId The lead.
 * @return The lines.
 */
async function linesOf(leadId: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/leadProduct`, {
		params: { lead: leadId, _limit: '20' },
	})
	expect(response.ok()).toBeTruthy()
	const rows = ((await response.json()).results ?? []) as Array<
		Record<string, unknown>
	>
	for (const row of rows) {
		if (!made.some((m) => m.id === idOf(row))) {
			made.push({ schema: 'leadProduct', id: idOf(row) })
		}
	}
	return rows
}

/**
 * The lead page's "Products on this lead" table.
 *
 * @param page The page.
 * @param leadId The lead.
 * @return The table's region.
 */
async function openLeadLines(page: Page, leadId: string): Promise<Locator> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const lines = page
		.locator('main')
		.getByRole('region', { name: 'Products on this lead' })
	await expect(lines).toBeVisible({ timeout: 60_000 })
	return lines
}

/**
 * A line on a lead, written straight to the register.
 *
 * @param leadId The lead.
 * @param productId The product.
 * @param quantity The quantity.
 * @param unitPrice The unit price.
 * @return The line's id.
 */
async function createLine(
	leadId: string,
	productId: string,
	quantity: number,
	unitPrice: number,
): Promise<string> {
	return create('leadProduct', {
		lead: leadId,
		product: productId,
		quantity,
		unitPrice,
		unit: 'piece',
		discount: 0,
		discountType: 'percent',
		total: quantity * unitPrice,
		priceSource: 'base',
	})
}

/**
 * Open the Edit dialog of the line's row.
 *
 * @param page The page.
 * @param row The line's row.
 * @return The dialog.
 */
async function openEdit(page: Page, row: Locator): Promise<Locator> {
	await row.getByRole('button', { name: /actions/i }).click()
	await page.getByRole('menuitem', { name: 'Edit' }).click()
	const edit = page
		.getByRole('dialog')
		.filter({ has: page.getByRole('spinbutton', { name: 'Unit price' }) })
	await expect(edit).toBeVisible({ timeout: 30_000 })
	return edit
}

test.describe('the lines of a lead', () => {
	const product = `Cloud Server License ${RUN}`
	let productId = ''

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		productId = await create('product', {
			name: product,
			unitPrice: 500,
			unit: 'piece',
			type: 'service',
			status: 'active',
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a lead without lines says so and offers Add product', async ({ page }) => {
		test.setTimeout(150_000)
		const leadId = await createLead(`E2E-EMPTY-${RUN}`)
		const lines = await openLeadLines(page, leadId)
		await expect(lines).toContainText('No products quoted on this deal yet.')
		await expect(
			page.locator('main').getByRole('button', { name: 'Add product' }),
		).toBeVisible()
		await expect(
			lines.getByRole('row', { name: new RegExp(product) }),
		).toHaveCount(0)
	})

	test('changing the quantity from 2 to 5 makes the total 2,500', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const leadId = await createLead(`E2E-QTY-${RUN}`)
		await createLine(leadId, productId, 2, 500)
		const lines = await openLeadLines(page, leadId)
		const row = lines.getByRole('row', { name: new RegExp(product) })
		await expect(row.getByRole('cell', { name: '€1,000.00' })).toBeVisible({
			timeout: 30_000,
		})

		const edit = await openEdit(page, row)
		await edit.getByRole('spinbutton', { name: 'Quantity' }).fill('5')
		await edit.getByRole('button', { name: /^(Save|Update)$/ }).click()
		await expect(edit).toHaveCount(0, { timeout: 30_000 })

		await expect(row.getByRole('cell', { name: '€2,500.00' })).toBeVisible({
			timeout: 30_000,
		})
		const stored = await linesOf(leadId)
		expect(stored).toHaveLength(1)
		expect(Number(stored[0].quantity)).toBe(5)
		expect(Number(stored[0].total)).toBe(2500)
	})

	test('a discount of 10 percent on 5 at 100 makes the total 450', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const leadId = await createLead(`E2E-DISC-${RUN}`)
		await createLine(leadId, productId, 5, 100)
		const lines = await openLeadLines(page, leadId)
		const row = lines.getByRole('row', { name: new RegExp(product) })
		await expect(row.getByRole('cell', { name: '€500.00' })).toBeVisible({
			timeout: 30_000,
		})

		const edit = await openEdit(page, row)
		await edit.getByRole('spinbutton', { name: 'Discount' }).fill('10')
		await edit.getByRole('button', { name: /^(Save|Update)$/ }).click()
		await expect(edit).toHaveCount(0, { timeout: 30_000 })

		await expect(row.getByRole('cell', { name: '€450.00' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(row).toContainText('10%')
		const stored = await linesOf(leadId)
		expect(Number(stored[0].discount)).toBe(10)
		expect(Number(stored[0].total)).toBe(450)
	})
})
