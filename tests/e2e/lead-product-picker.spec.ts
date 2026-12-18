/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product picker of the Add product dialog on a lead: it finds a product by its name or its SKU.
 * (The picker also offers inactive products; the spec's active-only scenario is not implemented, so it is not claimed here.)
 *
 * Products and the lead are made through OpenRegister's object API and removed afterwards.
 *
 * @e2e product-catalog::product-search-by-name-in-lead-dialog
 * @e2e product-catalog::product-search-by-sku-in-lead-dialog
 *
 * @spec openspec/specs/product-catalog/spec.md#requirement-product-search-and-selection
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

const ACTIVE = `Pickerbox ${RUN}`
const SKU = `PB-${RUN}`

let api: APIRequestContext
let leadId = ''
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
 * The lead's lines as stored, remembered for the clean-up.
 *
 * @return The lines.
 */
async function linesOf(): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/leadProduct`, {
		params: { lead: leadId, _limit: '20' },
	})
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
 * The lead page's "Products on this lead" region.
 *
 * @param page The page.
 * @return The region.
 */
async function openLines(page: Page): Promise<Locator> {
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
 * Open the Add product dialog and its product picker.
 *
 * @param page The page.
 * @return The dialog and the picker.
 */
async function openPicker(page: Page): Promise<{ dialog: Locator; pick: Locator }> {
	await page.locator('main').getByRole('button', { name: 'Add product' }).click()
	const dialog = page
		.getByRole('dialog')
		.filter({ hasText: 'Create Lead Product' })
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	const pick = dialog.getByRole('combobox', { name: 'Product', exact: true })
	await pick.click()
	return { dialog, pick }
}

test.describe('product picker on a lead', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		await create('product', {
			name: ACTIVE,
			sku: SKU,
			unitPrice: 10,
			type: 'product',
			status: 'active',
		})
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		leadId = await create('lead', {
			title: `E2E-PICKER-${RUN}`,
			status: 'open',
			pipeline: idOf(pipeline),
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('typing part of a name, in any case, finds the product', async ({ page }) => {
		test.setTimeout(180_000)
		await openLines(page)
		const { pick } = await openPicker(page)
		await pick.pressSequentially(ACTIVE.toLowerCase().slice(3))
		await expect(
			page.getByRole('option').filter({ hasText: ACTIVE }),
		).toHaveCount(1, { timeout: 30_000 })
	})

	test('typing a SKU finds the product', async ({ page }) => {
		test.setTimeout(180_000)
		await openLines(page)
		const { pick } = await openPicker(page)
		await pick.pressSequentially(SKU)
		await expect(
			page.getByRole('option').filter({ hasText: ACTIVE }),
		).toHaveCount(1, { timeout: 30_000 })
	})
})
