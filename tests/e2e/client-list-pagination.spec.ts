/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client list shows one page of clients with the total beside it, every
 * row carrying name, type, e-mail and phone, and a pager that walks through
 * the rest. The board draws eight rows a page (manifest `pagination.limit`),
 * so 35 clients fill four full pages and a last page of three.
 *
 *   @e2e client-management::display-client-list-with-default-settings
 *   @e2e client-management::paginate-client-list
 *
 * Thirty-five clients are made through OpenRegister's object API under a run
 * prefix, the list is narrowed to them with its search field, and they are
 * removed afterwards.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-list-view
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute, openIndexSearch } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const TOTAL = 35
const PAGE_SIZE = 8

let api: APIRequestContext
const made: string[] = []

/**
 * The rows of the client list.
 *
 * @param page The page.
 * @return The body rows.
 */
function rows(page: Page): Locator {
	return page.locator('#content-vue table tbody tr')
}

/**
 * The names the list shows on the current page.
 *
 * @param page The page.
 * @return One name per row, in order.
 */
async function shownNames(page: Page): Promise<string[]> {
	const text = await rows(page).locator('td').allInnerTexts()
	return text
		.map((cell) => cell.trim())
		.filter((cell) => cell.startsWith(`${RUN} list `))
}

/**
 * Open the client list narrowed to this run's clients.
 *
 * @param page The page.
 */
async function openNarrowedList(page: Page): Promise<void> {
	await gotoAppRoute(page, '/clients')
	await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
	const field = await openIndexSearch(page)
	await field.fill(`${RUN} list `)
	await expect(page.getByTestId('cn-pagination-board-count')).toHaveText(
		`${PAGE_SIZE} of ${TOTAL}`,
		{ timeout: 30_000 },
	)
}

test.describe('the client list pages', () => {
	test.beforeAll(async () => {
		test.setTimeout(180_000)
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		for (let i = 0; i < TOTAL; i++) {
			const number = String(i).padStart(2, '0')
			const response = await api.post(`${OR}/client`, {
				data: {
					name: `${RUN} list ${number}`,
					type: i % 2 === 0 ? 'organization' : 'person',
					email: `list${number}-${RUN}@example.test`,
					phone: `06120000${number}`,
					contactsUid: `e2e-pg-${RUN}-${i}`,
				},
			})
			expect(
				response.ok(),
				`creating a client: ${response.status()} ${(await response.text()).slice(0, 300)}`,
			).toBeTruthy()
			const body = await response.json()
			made.push(String(body.id ?? body['@self']?.id))
		}
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await api.delete(`${OR}/client/${id}`)
		}
		await api.dispose()
	})

	test('the list opens on its first page with the total beside it and name, type, e-mail and phone on every row', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await openNarrowedList(page)

		await expect(rows(page)).toHaveCount(PAGE_SIZE)
		await expect(page.getByTestId('cn-pagination-board-count')).toHaveText(
			`${PAGE_SIZE} of ${TOTAL}`,
		)
		const first = rows(page).filter({ hasText: `${RUN} list 00` })
		await expect(first).toHaveCount(1)
		await expect(first).toContainText('Organisation')
		await expect(first).toContainText(`list00-${RUN}@example.test`)
		await expect(first).toContainText('0612000000')
		const second = rows(page).filter({ hasText: `${RUN} list 01` })
		await expect(second).toContainText('Person')
		await expect(second).toContainText(`list01-${RUN}@example.test`)
		await expect(second).toContainText('0612000001')
		// Nothing past the first page is drawn on it.
		await expect(rows(page).filter({ hasText: `${RUN} list 08` })).toHaveCount(0)
	})

	test('the pager counts the pages and each page shows the clients that follow, down to the short last page', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		await openNarrowedList(page)

		const pager = page.getByRole('navigation', { name: 'Pagination' })
		// 35 clients at 8 a page are five pages: 1 to 5 and nothing beyond.
		await expect(
			pager.getByRole('button', { name: '5', exact: true }),
		).toBeVisible()
		await expect(
			pager.getByRole('button', { name: '6', exact: true }),
		).toHaveCount(0)

		const seen: string[] = [...(await shownNames(page))]
		expect(seen).toHaveLength(PAGE_SIZE)

		for (const [number, count] of [
			[2, PAGE_SIZE],
			[3, PAGE_SIZE],
			[4, PAGE_SIZE],
			[5, TOTAL - 4 * PAGE_SIZE],
		] as const) {
			await pager
				.getByRole('button', { name: String(number), exact: true })
				.click()
			await expect(
				pager.getByRole('button', { name: String(number), exact: true }),
			).toHaveAttribute('aria-current', 'page')
			await expect(rows(page)).toHaveCount(count, { timeout: 30_000 })
			const names = await shownNames(page)
			expect(names).toHaveLength(count)
			for (const name of names) {
				expect(seen, `${name} is not on an earlier page`).not.toContain(name)
			}
			seen.push(...names)
		}
		// Every client of the run was reached exactly once.
		expect(new Set(seen).size).toBe(TOTAL)
		await expect(page.getByTestId('cn-pagination-board-count')).toHaveText(
			`${TOTAL - 4 * PAGE_SIZE} of ${TOTAL}`,
		)
	})
})
