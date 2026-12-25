/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A negotiated price on a lead line: 25 hours of a product with a quantity
 * tier (12 an hour, 10 from 20 hours) are priced at 10 with "Quantity price".
 * Sanne opens the line's Edit and types 9: the line keeps 9, says "Set by
 * hand" and no longer shows the tier label, on the page and as stored.
 *
 *   @e2e product-catalog-quoting::negotiated-price
 *
 * The product and the lead are made through the OpenRegister API and removed
 * afterwards; the line is added with the lead page's "Add product" and edited
 * with its row Edit.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-negotiated-price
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

test.describe('a negotiated price on a lead line', () => {
	const product = `Advies ${RUN}`
	let leadId = ''

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		await create('product', {
			name: product,
			unitPrice: 12,
			unit: 'uur',
			type: 'service',
			status: 'active',
			priceTiers: [{ minQuantity: 20, unitPrice: 10 }],
		})
		leadId = await createLead(`E2E-NEGO-${RUN}`)
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a typed unit price of 9 stays and the tier label goes', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const lines = await openLeadLines(page, leadId)
		await page
			.locator('main')
			.getByRole('button', { name: 'Add product' })
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Create Lead Product' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		const pick = dialog.getByRole('combobox', { name: 'Product', exact: true })
		await pick.click()
		await pick.pressSequentially(product)
		await page
			.getByRole('option')
			.filter({ hasText: product })
			.filter({ hasNotText: /create|new|nieuw/i })
			.first()
			.click()
		await dialog.getByRole('spinbutton', { name: 'Quantity' }).fill('25')
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const row = lines.getByRole('row', { name: new RegExp(product) })
		await expect(row.getByRole('cell', { name: 'Quantity price' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(row.getByRole('cell', { name: '€10.00' })).toBeVisible()

		// The row's Edit, then a negotiated unit price of 9.
		await row.getByRole('button', { name: /actions/i }).click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const edit = page
			.getByRole('dialog')
			.filter({ has: page.getByRole('spinbutton', { name: 'Unit price' }) })
		await expect(edit).toBeVisible({ timeout: 30_000 })
		await edit.getByRole('spinbutton', { name: 'Unit price' }).fill('9')
		await edit.getByRole('button', { name: /^(Save|Update)$/ }).click()
		await expect(edit).toHaveCount(0, { timeout: 30_000 })

		await expect(row.getByRole('cell', { name: '€9.00' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(row.getByRole('cell', { name: 'Set by hand' })).toBeVisible()
		await expect(row.getByRole('cell', { name: 'Quantity price' })).toHaveCount(
			0,
		)
		const stored = await linesOf(leadId)
		expect(stored).toHaveLength(1)
		expect(Number(stored[0].unitPrice)).toBe(9)
		expect(stored[0].priceSource).toBe('manual')

		// It stays after a reload: nothing re-prices it at the tier.
		await page.reload()
		const again = (await openLeadLines(page, leadId)).getByRole('row', {
			name: new RegExp(product),
		})
		await expect(again.getByRole('cell', { name: '€9.00' })).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			again.getByRole('cell', { name: 'Quantity price' }),
		).toHaveCount(0)
	})
})
