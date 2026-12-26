/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The server keeps a quote's totals with its lines: on the quote page, a line
 * added with "Add own line" moves Total excl. VAT, the VAT at the quote's
 * rate and Total incl. VAT under the Lines table.
 *
 *   @e2e product-catalog-quoting::a-line-is-added
 *
 * The lead, the quote at 9% VAT and its first line (2 x 100 less 10%) are made
 * through the OpenRegister API and removed afterwards; the second line is
 * added on the page.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-the-server-keeps-the-quote-totals-with-its-lines
 */

import type { APIRequestContext } from '@playwright/test'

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
 * The quote's stored totals.
 *
 * @param id The quote.
 * @return Subtotal, VAT and total.
 */
async function totalsOf(id: string): Promise<Array<unknown>> {
	const response = await api.get(`${OR}/salesQuote/${id}`)
	expect(response.ok()).toBeTruthy()
	const quote = await response.json()
	return [quote.subtotal, quote.vatAmount, quote.total]
}

test.describe('the quote totals follow its lines', () => {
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

	test('a line added on the quote page moves the totals under the lines', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadId = await create('lead', {
			title: `E2E-QTOT-${RUN}`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
		})
		const quoteId = await create('salesQuote', {
			title: `E2E totals ${RUN}`,
			lead: leadId,
			vatRate: 9,
		})
		await create('salesQuoteLine', {
			quote: quoteId,
			kind: 'own',
			description: `Adviesuur ${RUN}`,
			quantity: 2,
			unitPrice: 100,
			discount: 10,
		})
		// The first line already reached the quote: 180 at 9%.
		await expect
			.poll(() => totalsOf(quoteId), { timeout: 15_000 })
			.toEqual([180, 16.2, 196.2])

		await gotoAppRoute(page, `/quotes/${quoteId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		const main = page.locator('main')
		await expect(main.getByText('Total excl. VAT')).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			main.getByRole('definition').filter({ hasText: '€180.00' }),
		).toBeVisible()

		await main.getByRole('button', { name: 'Add own line' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Create Quote line' })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.locator('#cn-form-description').fill(`Kabel ${RUN}`)
		await dialog.locator('#cn-form-quantity').fill('1')
		await dialog.locator('#cn-form-unitPrice').fill('20')
		await dialog.getByRole('button', { name: /^(Create|Save)$/ }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		await expect
			.poll(() => totalsOf(quoteId), { timeout: 15_000 })
			.toEqual([200, 18, 218])
		const created = await api.get(`${OR}/salesQuoteLine`, {
			params: { quote: quoteId, _limit: '10' },
		})
		for (const row of ((await created.json()).results ?? []) as Array<
			Record<string, unknown>
		>) {
			const id = String(
				row.id ?? (row['@self'] as Record<string, unknown>)?.id,
			)
			if (!made.some((m) => m.id === id)) {
				made.push({ schema: 'salesQuoteLine', id })
			}
		}

		await page.reload()
		await expect(
			main.getByRole('row').filter({ hasText: `Kabel ${RUN}` }),
		).toBeVisible({ timeout: 60_000 })
		await expect(main.getByText('Total excl. VAT')).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€200.00' }),
		).toBeVisible()
		await expect(main.getByText('VAT 9%')).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€18.00' }),
		).toBeVisible()
		await expect(
			main.getByRole('definition').filter({ hasText: '€218.00' }),
		).toBeVisible()
	})
})
