/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A lead made without a source is stored without one, and the list shows no
 * source line for it, where a lead with a source shows it under the title.
 *
 *   @e2e lead-management::28-leave-source-unset
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2els${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made = new Set<string>()

/**
 * The id an OpenRegister answer carries.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as { id?: string } | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

/**
 * Find a lead by its exact title.
 *
 * @param title The title.
 * @return The stored lead, or undefined.
 */
async function findLead(
	title: string,
): Promise<Record<string, unknown> | undefined> {
	const response = await api.get(`${OR}/lead`, {
		params: { _search: title, _limit: '20' },
	})
	expect(response.ok()).toBeTruthy()
	const lead = ((await response.json()).results ?? []).find(
		(r: Record<string, unknown>) => r.title === title,
	)
	if (lead) {
		made.add(idOf(lead))
	}
	return lead
}

/**
 * Open the leads list with no filter chips and a search.
 *
 * @param page The page.
 * @param term The search.
 */
async function openLeadList(page: Page, term: string): Promise<void> {
	await gotoAppRoute(page, '/leads')
	await expect(page.getByTestId('cn-object-list')).toBeVisible({ timeout: 30_000 })
	const clear = page.getByTestId('cn-actions-bar-clear-all')
	await clear.waitFor({ state: 'visible', timeout: 5_000 }).catch(() => {})
	if (await clear.isVisible().catch(() => false)) {
		await clear.click()
	}
	await expect(page.getByTestId('cn-actions-bar-filter-chip')).toHaveCount(0)
	await page.getByPlaceholder('Filter by title or client').fill(term)
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
})

test.afterAll(async () => {
	test.setTimeout(120_000)
	for (const id of made) {
		await api.delete(`${OR}/lead/${id}`).catch(() => undefined)
	}
	await api.dispose()
})

test.describe('a lead without a source', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e lead-management::28-leave-source-unset
	test('is stored without one and its list row has no source line', async ({
		page,
	}) => {
		const withSource = `${RUN} with source`
		const without = `${RUN} without source`

		// A lead that has a source, for contrast, made through the same form.
		await gotoAppRoute(page, '/leads')
		await page.getByTestId('cn-index-header-button-add').click()
		let dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('lead-create-save') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog.getByLabel('Title').fill(withSource)
		await dialog.getByRole('combobox', { name: 'Source' }).click()
		await page
			.getByRole('option', { name: 'Website', exact: true })
			.first()
			.click()
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		// The lead the scenario describes: the source field left empty.
		await gotoAppRoute(page, '/leads')
		await page.getByTestId('cn-index-header-button-add').click()
		dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('lead-create-save') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog.getByLabel('Title').fill(without)
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		await expect
			.poll(async () => (await findLead(without))?.title, { timeout: 20_000 })
			.toBe(without)
		expect(((await findLead(without))!.source ?? '') as string).toBe('')
		expect((await findLead(withSource))!.source).toBe('website')

		await openLeadList(page, RUN)
		const rows = page.getByTestId('cn-object-row')
		const withRow = rows.filter({ hasText: withSource })
		const withoutRow = rows.filter({ hasText: without })
		await expect(withRow).toHaveCount(1, { timeout: 20_000 })
		await expect(withoutRow).toHaveCount(1)
		await expect(withRow.getByTestId('cn-cell-secondary')).toHaveText(/website/i)
		await expect(withoutRow.getByTestId('cn-cell-secondary')).toHaveCount(0)
	})
})
