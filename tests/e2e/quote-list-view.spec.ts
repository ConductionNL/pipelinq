/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Quotes list, reached from the main navigation: its table carries the
 * number, title, client, subtotal, total, status, sent and expiry columns; it
 * filters on every status, sorts on a column both ways and searches on the
 * quote number and the title.
 *
 *   @e2e product-catalog-quoting::quote-list-view
 *
 * A client, a lead and three quotes (a draft, a sent one and a rejected one)
 * are made through OpenRegister's object API, the statuses through the
 * lifecycle, and removed afterwards.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-list-and-overview-views-enterprise
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { navClick, openIndexSearch } from './helpers/pipelinq.ts'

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

/**
 * The rows of the list.
 *
 * @param page The page.
 * @return The rows.
 */
function rows(page: Page): Locator {
	return page.locator('#content-vue table tbody tr')
}

/**
 * The titles of the listed test quotes, in the order shown.
 *
 * @param page The page.
 * @param titles The test quotes' titles.
 * @return The titles in list order.
 */
async function order(page: Page, titles: string[]): Promise<string[]> {
	return (await rows(page).allInnerTexts()).map(
		(text) => titles.find((title) => text.includes(title)) ?? text,
	)
}

/**
 * Press one of the list's status filters; each carries its count ("Draft 1").
 *
 * @param page The page.
 * @param label The filter's label.
 * @return The filter button.
 */
async function statusFilter(page: Page, label: string): Promise<Locator> {
	const button = page
		.locator('#content-vue')
		.getByRole('group', { name: 'Quick filters' })
		.getByRole('button', { name: new RegExp(`^${label}( \\d+)?$`) })
	await button.click()
	await expect(button).toHaveAttribute('aria-pressed', 'true', { timeout: 10_000 })
	return button
}

test.describe('the Quotes list', () => {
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

	test('shows the quote columns, filters on status, sorts both ways and searches number and title', async ({
		page,
	}) => {
		test.setTimeout(240_000)
		const clientId = await create('client', {
			name: `${RUN} Gemeente ABC`,
			type: 'organization',
			contactsUid: `e2e-ql-${RUN}`,
		})
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const leadId = await create('lead', {
			title: `${RUN} portal`,
			status: 'open',
			pipeline: idOf(pipeline),
			client: clientId,
		})
		const titles = [`${RUN} Alpha`, `${RUN} Bravo`, `${RUN} Charlie`]
		const ids: string[] = []
		for (const [i, title] of titles.entries()) {
			ids.push(
				await create('salesQuote', {
					title,
					lead: leadId,
					client: clientId,
					vatRate: 21,
					subtotal: 1000 * (i + 1),
					vatAmount: 210 * (i + 1),
					total: 1210 * (i + 1),
				}),
			)
		}
		await transition(ids[1], 'send')
		await transition(ids[2], 'send')
		await transition(ids[2], 'reject')
		const number = String(
			(await (await api.get(`${OR}/salesQuote/${ids[0]}`)).json()).number,
		)

		await page.goto(`${BASE_URL}/index.php/apps/pipelinq/`)
		await navClick(page, 'Quotes', /\/quotes(\?|$)/)
		const table = page.locator('#content-vue table').first()
		await expect(table).toBeVisible({ timeout: 60_000 })
		await expect(table.getByRole('columnheader')).toContainText([
			'Number',
			'Title',
			'Client',
			'Subtotal',
			'Total',
			'Status',
			'Sent on',
			'Expires on',
		])

		// Search on the title, then on the quote number.
		const field = await openIndexSearch(page)
		await field.fill(RUN)
		await expect(rows(page)).toHaveCount(3, { timeout: 30_000 })
		const alpha = rows(page).filter({ hasText: titles[0] })
		await expect(alpha).toContainText(`${RUN} Gemeente ABC`)
		await expect(alpha).toContainText('1,000.00')
		await expect(alpha).toContainText('1,210.00')
		await field.fill(number)
		await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
		await expect(rows(page).first()).toContainText(titles[0])
		await field.fill(RUN)
		await expect(rows(page)).toHaveCount(3, { timeout: 30_000 })

		// Sorting on Title, both ways.
		const header = table.getByRole('columnheader', { name: /^Title/ }).first()
		for (const [direction, expected] of [
			['ascending', titles],
			['descending', [...titles].reverse()],
		] as const) {
			await expect(async () => {
				if ((await header.getAttribute('aria-sort')) !== direction) {
					await header
						.getByRole('button', { name: 'Title', exact: true })
						.click()
				}
				await expect(header).toHaveAttribute('aria-sort', direction, {
					timeout: 3_000,
				})
			}).toPass({ timeout: 30_000 })
			await expect
				.poll(() => order(page, titles), { timeout: 30_000 })
				.toEqual(expected)
		}

		// A filter per status.
		for (const [label, title] of [
			['Draft', titles[0]],
			['Sent', titles[1]],
			['Rejected', titles[2]],
		] as const) {
			await expect(await statusFilter(page, label)).toHaveText(
				new RegExp(`^${label}\\s*1$`),
			)
			await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
			await expect(rows(page).first()).toContainText(title)
		}
		for (const label of ['Accepted', 'Expired']) {
			await statusFilter(page, label)
			await expect(rows(page).filter({ hasText: RUN })).toHaveCount(0, {
				timeout: 30_000,
			})
		}
	})
})
