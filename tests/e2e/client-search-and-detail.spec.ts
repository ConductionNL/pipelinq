/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Finding clients by name and reading one client's page.
 *
 *   @e2e client-management::search-clients-by-name
 *   @e2e client-management::view-organization-client-detail
 *   @e2e client-management::view-person-client-detail
 *
 * The clients are made through OpenRegister's object API and removed
 * afterwards; the search and the pages are driven in the browser. The page
 * shows an organisation's name, type, address, e-mail and phone; it does not
 * list the website or tax ID on the overview, so those are not asserted.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-list-view
 * @spec openspec/specs/client-management/spec.md#requirement-client-detail-view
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

let api: APIRequestContext
const made: string[] = []

/**
 * Create one client and remember it for the clean-up.
 *
 * @param data The client.
 * @return The new client's id.
 */
async function client(data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/client`, {
		data: { contactsUid: `e2e-csd-${RUN}-${made.length}`, ...data },
	})
	expect(
		response.ok(),
		`creating a client: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push(id)
	return id
}

/**
 * The rows of the client list.
 *
 * @param page The page.
 * @return The body rows.
 */
function rows(page: Page): Locator {
	return page.locator('#content-vue table tbody tr')
}

test.describe('searching clients and reading a client page', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await api.delete(`${OR}/client/${id}`)
		}
		await api.dispose()
	})

	test('a search on part of a name lists the matching clients and hides the others', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await client({ name: `${RUN} Jan de Vries`, type: 'person' })
		await client({ name: `${RUN} Gemeente Utrecht`, type: 'organization' })
		await client({ name: `${RUN} Gemeente Amsterdam`, type: 'organization' })
		await client({ name: `${RUN} Acme B.V.`, type: 'organization' })

		await gotoAppRoute(page, '/clients')
		await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
		const field = await openIndexSearch(page)
		await field.fill(`${RUN} Gemeente`)
		await expect(
			rows(page).filter({ hasText: `${RUN} Gemeente Utrecht` }),
		).toHaveCount(1, { timeout: 30_000 })
		await expect(
			rows(page).filter({ hasText: `${RUN} Gemeente Amsterdam` }),
		).toHaveCount(1)
		await expect(
			rows(page).filter({ hasText: `${RUN} Jan de Vries` }),
		).toHaveCount(0)
		await expect(rows(page).filter({ hasText: `${RUN} Acme B.V.` })).toHaveCount(
			0,
		)
	})

	test('an organisation client page shows its properties and the type Organisation', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client({
			name: `${RUN} Acme Corporation`,
			type: 'organization',
			email: `info@acme-${RUN}.nl`,
			phone: '+31 20 555 0123',
			website: `https://www.acme-${RUN}.nl`,
			taxID: '12345678',
			address: 'Keizersgracht 100, 1015 AA Amsterdam',
		})
		await gotoAppRoute(page, `/clients/${id}`)
		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toBeVisible({ timeout: 60_000 })
		await expect(
			detail.getByText(`${RUN} Acme Corporation`).first(),
		).toBeVisible()
		await expect(
			detail.getByText('Organisation', { exact: true }).first(),
		).toBeVisible()
		await expect(
			detail.getByRole('link', { name: 'Email them' }),
		).toHaveAttribute('href', `mailto:info@acme-${RUN}.nl`)
		await expect(
			detail.getByRole('link', { name: 'Call them' }),
		).toHaveAttribute('href', 'tel:+31205550123')
		await expect(
			detail.getByText('Keizersgracht 100, 1015 AA Amsterdam').first(),
		).toBeVisible()
	})

	test('a person client page shows its properties as a Person and no tax ID', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client({
			name: `${RUN} Jan de Vries`,
			type: 'person',
			email: `jan@devries-${RUN}.nl`,
		})
		await gotoAppRoute(page, `/clients/${id}`)
		const detail = page.getByTestId('cn-detail-page')
		await expect(detail).toBeVisible({ timeout: 60_000 })
		await expect(detail.getByText(`${RUN} Jan de Vries`).first()).toBeVisible()
		// The app calls a person client a "Resident".
		await expect(
			detail.getByText('Resident', { exact: true }).first(),
		).toBeVisible()
		await expect(
			detail.getByRole('link', { name: 'Email them' }),
		).toHaveAttribute('href', `mailto:jan@devries-${RUN}.nl`)
		await expect(detail.getByText(/Tax ID|Chamber of Commerce/i)).toHaveCount(0)
	})
})
