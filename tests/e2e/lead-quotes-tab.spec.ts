/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A lead with three quotes, two turned down and the third accepted, lists all
 * three on its Quotes tab with their number, version, status and total; the
 * accepted one carries a green (success) status badge and the turned-down ones
 * a red one, and "Make quote" stays on the lead to make another.
 *
 *   @e2e product-catalog-quoting::multiple-quotes-per-lead
 *
 * The lead and its quotes are made through OpenRegister's object API, with
 * their totals written directly and their status reached through the
 * lifecycle (send, then reject or accept), and removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-list-and-overview-views-enterprise
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
	openActionsOverflow,
	openDetailTab,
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
 * Run a lifecycle transition on an object (a quote is created as a draft).
 *
 * @param id The object.
 * @param action The transition, e.g. send.
 */
async function transition(id: string, action: string): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action } },
	)
	expect(
		response.ok(),
		`${action}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

test.describe('the quotes of a lead', () => {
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

	test('three quotes on a lead are listed with number, version, status and total, the accepted one in green', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadId = await create('lead', {
			title: `${RUN} Gemeente ABC portal`,
			status: 'open',
			pipeline: idOf(pipeline),
		})
		const quotes = [
			{
				number: `E2E-${RUN}-1`,
				version: 1,
				status: 'rejected',
				subtotal: 20000,
				vatAmount: 4200,
				total: 24200,
			},
			{
				number: `E2E-${RUN}-2`,
				version: 2,
				status: 'rejected',
				subtotal: 18000,
				vatAmount: 3780,
				total: 21780,
			},
			{
				number: `E2E-${RUN}-3`,
				version: 3,
				status: 'accepted',
				subtotal: 17000,
				vatAmount: 3570,
				total: 20570,
			},
		]
		for (const { status, ...quote } of quotes) {
			const id = await create('salesQuote', {
				...quote,
				title: `${RUN} Portal v${quote.version}`,
				lead: leadId,
				vatRate: 21,
			})
			await transition(id, 'send')
			await transition(id, status === 'accepted' ? 'accept' : 'reject')
		}

		await gotoAppRoute(page, `/leads/${leadId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		const main = page.locator('main')
		await openDetailTab(main, /^Quotes/, 60_000)
		const table = main.getByRole('table').filter({ hasText: `E2E-${RUN}-1` })
		await expect(table).toBeVisible({ timeout: 30_000 })
		await expect(table.getByRole('columnheader')).toContainText([
			'Number',
			'Title',
			'Version',
			'Status',
			'Total',
		])

		const expected = [
			['1', 'rejected', '24,200.00'],
			['2', 'rejected', '21,780.00'],
			['3', 'accepted', '20,570.00'],
		]
		for (const [i, [version, status, total]] of expected.entries()) {
			const row = table
				.getByRole('row')
				.filter({ hasText: `E2E-${RUN}-${i + 1}` })
			await expect(row).toBeVisible()
			await expect(row.getByRole('cell').nth(2)).toHaveText(version)
			await expect(row).toContainText(new RegExp(status, 'i'))
			await expect(row).toContainText(total)
		}

		const accepted = table
			.getByRole('row')
			.filter({ hasText: `E2E-${RUN}-3` })
			.locator('[class*="badge"]')
			.first()
		await expect(accepted).toHaveClass(/success/)
		const rejected = table
			.getByRole('row')
			.filter({ hasText: `E2E-${RUN}-1` })
			.locator('[class*="badge"]')
			.first()
		await expect(rejected).toHaveClass(/error/)

		// Another quote can still be made on the lead.
		await openActionsOverflow(page)
		await expect(
			page
				.getByRole('menuitem', { name: 'Make quote' })
				.or(page.getByRole('button', { name: 'Make quote' }))
				.first(),
		).toBeVisible()
	})
})
