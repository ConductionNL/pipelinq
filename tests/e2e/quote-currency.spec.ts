/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Multi-currency support consideration: the quote's amounts are not tied to
 * EUR in the data model. A quote made without a currency is stored with
 * currency "EUR" (the field's default), and a quote in USD shows its totals
 * under the Lines table with the dollar sign, from its own currency field.
 *
 *   @e2e product-catalog-quoting::multi-currency-support-consideration
 *
 * The leads, quotes and lines are made through the OpenRegister API and
 * removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-multi-currency-support-consideration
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
 * A quote with one line of 100 at 21% VAT on a fresh lead.
 *
 * @param title The quote's title.
 * @param extra Extra quote fields.
 * @return The quote's id.
 */
async function quoteWithLine(
	title: string,
	extra: Record<string, unknown>,
): Promise<string> {
	const pipelines = await api.get(`${OR}/pipeline`, { params: { _limit: '1' } })
	const pipeline = ((await pipelines.json()).results ?? [])[0]
	expect(pipeline, 'the instance has a pipeline to put the lead on').toBeTruthy()
	const leadId = await create('lead', {
		title: `E2E-QCUR-${title}`,
		status: 'open',
		pipeline: String(pipeline.id ?? pipeline['@self']?.id),
	})
	const id = await create('salesQuote', {
		title,
		lead: leadId,
		vatRate: 21,
		...extra,
	})
	await create('salesQuoteLine', {
		quote: id,
		kind: 'own',
		description: `Regel ${title}`,
		quantity: 1,
		unitPrice: 100,
	})
	await expect
		.poll(
			async () =>
				Number(
					(await (await api.get(`${OR}/salesQuote/${id}`)).json()).total
						?? 0,
				),
			{ timeout: 15_000 },
		)
		.toBe(121)
	return id
}

test.describe('the currency of a quote', () => {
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

	test('a quote defaults to EUR and a USD quote shows its totals in dollars', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const euro = await quoteWithLine(`E2E euro ${RUN}`, {})
		expect(
			(await (await api.get(`${OR}/salesQuote/${euro}`)).json()).currency,
			'the currency field defaults to EUR',
		).toBe('EUR')
		const dollar = await quoteWithLine(`E2E dollar ${RUN}`, { currency: 'USD' })

		for (const [id, total, other] of [
			[euro, '€121.00', '$121.00'],
			[dollar, '$121.00', '€121.00'],
		] as const) {
			await gotoAppRoute(page, `/quotes/${id}`)
			await dismissWalkthrough(page)
			await dismissSupportDialog(page)
			const main = page.locator('main')
			await expect(main.getByText('Total incl. VAT')).toBeVisible({
				timeout: 60_000,
			})
			await expect(
				main.getByRole('definition').filter({ hasText: total }),
			).toBeVisible()
			await expect(
				main.getByRole('definition').filter({ hasText: other }),
			).toHaveCount(0)
		}
	})
})
