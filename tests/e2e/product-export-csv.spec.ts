/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The product list exported as CSV from its Actions menu: every product under
 * a header row, with the values the products were saved with.
 *
 *   @e2e product-catalog::export-products-to-csv
 *
 * Not covered: the spec's file name `pipelinq-products-YYYY-MM-DD.csv` and its
 * column list (cost, unit, taxRate): the board's Download button names the file
 * `pipelinq_product_<date>_<time>.csv` and writes the schema's own columns.
 *
 * The products are made through OpenRegister's object API and removed
 * afterwards; the export goes through the page and the downloaded file is read
 * back.
 *
 * @spec openspec/specs/product-catalog/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import fs from 'fs'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: string[] = []

/**
 * Create one product and remember it for the clean-up.
 *
 * @param name The name, after the run prefix.
 * @param sku The SKU.
 * @param unitPrice The catalogue price.
 */
async function product(name: string, sku: string, unitPrice: number): Promise<void> {
	const response = await api.post(`${OR}/product`, {
		data: {
			name: `${RUN} ${name}`,
			sku,
			unitPrice,
			type: 'product',
			status: 'active',
		},
	})
	expect(response.ok(), `creating a product: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	made.push(String(body.id ?? body['@self']?.id))
}

/**
 * Split CSV text into records of fields (RFC 4180: quoted fields, doubled
 * quotes, line breaks inside quotes).
 *
 * @param text The file.
 * @return The records.
 */
function parseCsv(text: string): string[][] {
	const records: string[][] = []
	let record: string[] = []
	let field = ''
	let quoted = false
	for (let i = 0; i < text.length; i++) {
		const c = text[i]
		if (quoted) {
			if (c === '"' && text[i + 1] === '"') {
				field += '"'
				i++
			} else if (c === '"') {
				quoted = false
			} else {
				field += c
			}
		} else if (c === '"') {
			quoted = true
		} else if (c === ',') {
			record.push(field)
			field = ''
		} else if (c === '\n' || c === '\r') {
			if (c === '\r' && text[i + 1] === '\n') {
				i++
			}
			record.push(field)
			records.push(record)
			record = []
			field = ''
		} else {
			field += c
		}
	}
	if (field !== '' || record.length > 0) {
		record.push(field)
		records.push(record)
	}
	return records.filter((r) => r.some((value) => value !== ''))
}

/**
 * Download the product list as CSV from the page's Download button and read
 * the file back.
 *
 * @param page The page, on the product list.
 * @return The file name, its header row and its records as objects by header.
 */
async function downloadCsv(page: Page): Promise<{
	filename: string
	header: string[]
	rows: Array<Record<string, string>>
}> {
	const download = page.waitForEvent('download', { timeout: 60_000 })
	await page.getByRole('button', { name: 'Download', exact: true }).click()
	const file = await download
	const path = await file.path()
	const [header, ...records] = parseCsv(
		fs.readFileSync(path, 'utf8').replace(/^\uFEFF/, ''),
	)
	const rows = records.map((record) =>
		Object.fromEntries(header.map((key, i) => [key, record[i] ?? ''])),
	)
	return { filename: file.suggestedFilename(), header, rows }
}

test.describe('the product list exported as CSV', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		await product('Export Widget', `EXP-A-${RUN}`, 12.5)
		await product('Export Gadget', `EXP-B-${RUN}`, 99)
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await api.delete(`${OR}/product/${id}`)
		}
		await api.dispose()
	})

	test('Export CSV gives every product under a header row with its saved values', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const all = await api.get(`${OR}/product`, { params: { _limit: '1' } })
		const total = Number((await all.json()).total)
		expect(total).toBeGreaterThanOrEqual(2)

		await gotoAppRoute(page, '/products')
		await expect(
			page.locator('#content-vue table tbody tr').first(),
		).toBeVisible({ timeout: 60_000 })
		const { filename, header, rows } = await downloadCsv(page)

		for (const field of ['name', 'sku', 'unitPrice']) {
			expect(header, `the header row names ${field}`).toContain(field)
		}
		expect(filename).toMatch(/\.csv$/)
		expect(rows).toHaveLength(total)
		const ours = rows.filter((row) => row.name.startsWith(`${RUN} Export`))
		expect(ours.map((row) => row.name).sort()).toEqual([
			`${RUN} Export Gadget`,
			`${RUN} Export Widget`,
		])
		const widget = ours.find((row) => row.name === `${RUN} Export Widget`)
		expect(widget?.sku).toBe(`EXP-A-${RUN}`)
		expect(Number(widget?.unitPrice)).toBe(12.5)
		const gadget = ours.find((row) => row.name === `${RUN} Export Gadget`)
		expect(gadget?.sku).toBe(`EXP-B-${RUN}`)
		expect(Number(gadget?.unitPrice)).toBe(99)
	})
})
