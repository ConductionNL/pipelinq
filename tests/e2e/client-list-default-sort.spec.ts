/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client list opens sorted by name, and its Name column head says so.
 *
 *   @e2e client-management::board-pqorganisations
 *
 * Three clients whose names sort differently from the order they were made in
 * are created through OpenRegister's object API and removed afterwards; the
 * list is read as it opens, before any click on a column.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-the-client-list-opens-sorted-by-name
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const RUN = Date.now().toString(36)

let api: APIRequestContext
const made: string[] = []

test.describe('the client list as it opens', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		// Made in reverse order, and named so they sort to the top of the list.
		for (const name of [
			'AAA Zuiderpark',
			'AAA Molenwijk',
			'AAA Buurtvereniging Oost',
		]) {
			const response = await api.post(`${OR}/client`, {
				data: {
					name: `${name} ${RUN}`,
					type: 'organization',
					contactsUid: `e2e-sort-${RUN}-${made.length}`,
				},
			})
			expect(
				response.ok(),
				`creating ${name}: ${response.status()}`,
			).toBeTruthy()
			made.push(String((await response.json()).id))
		}
	})

	test.afterAll(async () => {
		for (const id of made) {
			await api.delete(`${OR}/client/${id}`)
		}
		await api.dispose()
	})

	test('the rows run alphabetically by name and the Name column head shows as sorted', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await gotoAppRoute(page, '/clients')
		const rows = page.locator('#content-vue table tbody tr')
		await expect(rows.first()).toBeVisible({ timeout: 60_000 })

		const header = page
			.locator('#content-vue')
			.getByRole('columnheader', { name: /^Name/ })
			.first()
		await expect(header).toHaveAttribute('aria-sort', 'ascending')
		for (const other of ['Client type', 'Email', 'Phone']) {
			const head = page
				.locator('#content-vue')
				.getByRole('columnheader', { name: new RegExp(`^${other}`) })
				.first()
			await expect(
				head,
				`${other} is not the sorted column`,
			).not.toHaveAttribute('aria-sort', /ascending|descending/)
		}

		// The page's names, in the order shown, are in name order.
		const names = await page
			.locator('#content-vue table tbody tr')
			.evaluateAll((trs) =>
				trs.map((tr) => {
					const cells = Array.from(tr.querySelectorAll('td'))
					const head = Array.from(
						tr.closest('table')?.querySelectorAll('thead th') ?? [],
					).findIndex((th) => /^Name/.test((th.textContent ?? '').trim()))
					return (cells[head]?.textContent ?? '').trim()
				}),
			)
		const ours = names.filter((name) => name.endsWith(RUN))
		expect(ours).toEqual([
			`AAA Buurtvereniging Oost ${RUN}`,
			`AAA Molenwijk ${RUN}`,
			`AAA Zuiderpark ${RUN}`,
		])
		const sorted = [...names].sort((a, b) =>
			a.localeCompare(b, undefined, { sensitivity: 'base' }),
		)
		expect(names).toEqual(sorted)
	})
})
