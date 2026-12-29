/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client list (search by e-mail, filter by type, sort by name) and a
 * client changed and deleted from its own page.
 *
 *   @e2e client-management::search-clients-by-email
 *   @e2e client-management::filter-clients-by-type
 *   @e2e client-management::sort-clients-by-name
 *   @e2e client-management::edit-form-pre-populates-existing-values
 *   @e2e client-management::update-a-client-email
 *   @e2e client-management::clear-an-optional-field
 *   @e2e client-management::update-a-client-type-from-person-to-organization
 *   @e2e client-management::delete-a-client-with-no-linked-entities
 *
 * The clients are made through OpenRegister's object API and removed
 * afterwards; searching, filtering, sorting, editing and deleting go through
 * the page.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-list-view
 * @spec openspec/specs/client-management/spec.md#requirement-client-update
 * @spec openspec/specs/client-management/spec.md#requirement-client-deletion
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
		data: { contactsUid: `e2e-cle-${RUN}-${made.length}`, ...data },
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
 * The stored client.
 *
 * @param id The client.
 * @return The object, or null when it is gone.
 */
async function stored(id: string): Promise<Record<string, unknown> | null> {
	const response = await api.get(`${OR}/client/${id}`)
	return response.ok() ? await response.json() : null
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

/**
 * Narrow the client list with its search field.
 *
 * @param page The page.
 * @param term What to search.
 */
async function search(page: Page, term: string): Promise<void> {
	const field = await openIndexSearch(page)
	await field.fill(term)
}

/**
 * Open a client's page and its Edit dialog.
 *
 * @param page The page.
 * @param id The client.
 * @return The dialog.
 */
async function openEdit(page: Page, id: string): Promise<Locator> {
	await gotoAppRoute(page, `/clients/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await page
		.locator('#content-vue')
		.getByRole('button', { name: 'Edit', exact: true })
		.first()
		.click()
	const dialog = page.getByRole('dialog', { name: 'Edit' })
	await expect(
		dialog.getByRole('textbox', { name: 'Name', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	return dialog
}

/**
 * Save the Edit dialog and wait for it to close.
 *
 * @param dialog The dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(dialog).toHaveCount(0, { timeout: 30_000 })
}

/**
 * The fields an audit-trail "update" entry by the user changed. The client's
 * History tab lists only the newest five entries and counts every read, so a
 * page visit pushes the change off it; the trail itself is read here.
 *
 * @param id The client.
 * @return One list of changed fields per update by admin.
 */
async function updatesByAdmin(id: string): Promise<string[][]> {
	const response = await api.get(`${OR}/client/${id}/audit-trails`, {
		params: { _limit: '100' },
	})
	expect(
		response.ok(),
		`reading the audit trail: ${response.status()}`,
	).toBeTruthy()
	const entries = ((await response.json()).results ?? []) as Array<
		Record<string, unknown>
	>
	return entries
		.filter(
			(entry) => entry.action === 'update' && entry.user === ADMIN.username,
		)
		.map((entry) =>
			Object.keys((entry.changed ?? {}) as Record<string, unknown>),
		)
}

test.describe('the client list and a client page', () => {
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

	test('a search on part of an e-mail address finds the client', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await client({
			name: `${RUN} Acme B.V.`,
			type: 'organization',
			email: `info@acme-${RUN}.nl`,
		})
		await client({
			name: `${RUN} Jan de Vries`,
			type: 'person',
			email: `jan@devries-${RUN}.nl`,
		})

		await gotoAppRoute(page, '/clients')
		await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
		await search(page, `acme-${RUN}.nl`)
		await expect(rows(page).filter({ hasText: `${RUN} Acme B.V.` })).toHaveCount(
			1,
			{ timeout: 30_000 },
		)
		await expect(
			rows(page).filter({ hasText: `${RUN} Jan de Vries` }),
		).toHaveCount(0)
	})

	test('the Client type filter shows only organisations and clears back to all', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await client({ name: `${RUN} Filter Org`, type: 'organization' })
		await client({ name: `${RUN} Filter Person One`, type: 'person' })
		await client({ name: `${RUN} Filter Person Two`, type: 'person' })

		await gotoAppRoute(page, '/clients')
		await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
		await search(page, `${RUN} Filter`)
		await expect(rows(page)).toHaveCount(3, { timeout: 30_000 })

		const types = page.getByRole('group', { name: 'Client type' })
		if (!(await types.isVisible().catch(() => false))) {
			await page
				.locator('#content-vue')
				.getByRole('button', { name: 'Filter', exact: true })
				.click()
		}
		const organisations = types.getByRole('checkbox', {
			name: /^organization\b/,
		})
		await organisations.check({ force: true })
		await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
		await expect(rows(page).first()).toContainText(`${RUN} Filter Org`)
		await expect(rows(page).first()).toContainText('Organisation')

		await organisations.uncheck({ force: true })
		await expect(rows(page)).toHaveCount(3, { timeout: 30_000 })
	})

	test('sorting on Name puts the clients in name order, both ways', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await client({ name: `${RUN} Sort Gemeente Utrecht`, type: 'organization' })
		await client({ name: `${RUN} Sort Acme B.V.`, type: 'organization' })
		await client({ name: `${RUN} Sort Jan de Vries`, type: 'person' })
		const ascending = [
			`${RUN} Sort Acme B.V.`,
			`${RUN} Sort Gemeente Utrecht`,
			`${RUN} Sort Jan de Vries`,
		]

		await gotoAppRoute(page, '/clients')
		await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
		await search(page, `${RUN} Sort`)
		await expect(rows(page)).toHaveCount(3, { timeout: 30_000 })

		const header = page
			.locator('#content-vue')
			.getByRole('columnheader', { name: /^Name/ })
			.first()
		const names = async (): Promise<string[]> =>
			(await rows(page).allInnerTexts()).map(
				(text) => ascending.find((name) => text.includes(name)) ?? text,
			)
		for (const [direction, order] of [
			['descending', [...ascending].reverse()],
			['ascending', ascending],
		] as const) {
			await expect(async () => {
				if ((await header.getAttribute('aria-sort')) !== direction) {
					await header
						.getByRole('button', { name: 'Name', exact: true })
						.click()
				}
				await expect(header).toHaveAttribute('aria-sort', direction, {
					timeout: 3_000,
				})
			}).toPass({ timeout: 30_000 })
			await expect.poll(names, { timeout: 30_000 }).toEqual(order)
		}
	})

	test("the Edit dialog opens with the client's values filled in", async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client({
			name: `${RUN} Gemeente Utrecht`,
			type: 'organization',
			email: `info@utrecht-${RUN}.nl`,
			phone: '0302860000',
		})

		const dialog = await openEdit(page, id)
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toHaveValue(`${RUN} Gemeente Utrecht`)
		await expect(dialog.getByRole('textbox', { name: /^Email/ })).toHaveValue(
			`info@utrecht-${RUN}.nl`,
		)
		await expect(dialog.getByRole('textbox', { name: /^Phone/ })).toHaveValue(
			'0302860000',
		)
		await expect(dialog.getByText(/Organi\s*sation/).first()).toBeVisible()

		// Any field can be changed and saved.
		await dialog.getByRole('textbox', { name: /^Phone/ }).fill('0302861111')
		await save(dialog)
		await expect
			.poll(async () => (await stored(id))?.phone, { timeout: 15_000 })
			.toBe('0302861111')
	})

	test('an e-mail address added in Edit is stored, shown and written to the history', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await client({ name: `${RUN} Jan de Vries`, type: 'person' })

		const dialog = await openEdit(page, id)
		await expect(dialog.getByRole('textbox', { name: /^Email/ })).toHaveValue('')
		await dialog
			.getByRole('textbox', { name: /^Email/ })
			.fill(`jan-${RUN}@devries.nl`)
		await save(dialog)

		await expect
			.poll(async () => (await stored(id))?.email, { timeout: 15_000 })
			.toBe(`jan-${RUN}@devries.nl`)
		await page.reload()
		await expect(page.getByTestId('cn-detail-page')).toContainText(
			`jan-${RUN}@devries.nl`,
			{ timeout: 60_000 },
		)
		// The audit trail holds the change, by the user who made it.
		expect(
			(await updatesByAdmin(id)).some((fields) => fields.includes('email')),
		).toBe(true)
	})

	test('an e-mail address cleared in Edit is stored empty and written to the history', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await client({
			name: `${RUN} Utrecht Clear`,
			type: 'organization',
			email: `info@clear-${RUN}.nl`,
		})

		const dialog = await openEdit(page, id)
		await dialog.getByRole('textbox', { name: /^Email/ }).fill('')
		await save(dialog)

		await expect
			.poll(async () => (await stored(id))?.email ?? null, { timeout: 15_000 })
			.toBeFalsy()
		await page.reload()
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.getByTestId('cn-detail-page')).not.toContainText(
			`info@clear-${RUN}.nl`,
		)
		// The audit trail holds the change, by the user who made it.
		expect(
			(await updatesByAdmin(id)).some((fields) => fields.includes('email')),
		).toBe(true)
	})

	test('a person changed to an organisation keeps its name, e-mail and phone', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await client({
			name: `${RUN} De Vries Consultancy`,
			type: 'person',
			email: `jan@consult-${RUN}.nl`,
			phone: '0612345678',
		})

		const dialog = await openEdit(page, id)
		await dialog.getByRole('combobox', { name: 'Client type' }).click()
		await page.getByRole('option', { name: /^Organi\s*sation$/ }).click()
		await save(dialog)

		await expect
			.poll(async () => (await stored(id))?.type, { timeout: 15_000 })
			.toBe('organization')
		const after = await stored(id)
		expect(after?.name).toBe(`${RUN} De Vries Consultancy`)
		expect(after?.email).toBe(`jan@consult-${RUN}.nl`)
		expect(after?.phone).toBe('0612345678')
		await page.reload()
		await expect(
			page
				.getByTestId('cn-detail-page')
				.getByText('Organisation', { exact: true })
				.first(),
		).toBeVisible({ timeout: 60_000 })
	})

	test('a client without links is deleted from the list and is gone', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client({
			name: `${RUN} Test B.V. delete`,
			type: 'organization',
		})

		await gotoAppRoute(page, '/clients')
		await expect(rows(page).first()).toBeVisible({ timeout: 60_000 })
		await search(page, `${RUN} Test B.V. delete`)
		await expect(rows(page)).toHaveCount(1, { timeout: 30_000 })
		await page
			.getByRole('button', { name: `Actions for ${RUN} Test B.V. delete` })
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const confirm = page
			.getByRole('dialog')
			.filter({ hasText: /delete/i })
			.last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', { name: /^(Delete|Confirm|Yes)$/ })
			.last()
			.click()

		await expect
			.poll(async () => await stored(id), { timeout: 30_000 })
			.toBeNull()
		await expect(
			rows(page).filter({ hasText: `${RUN} Test B.V. delete` }),
		).toHaveCount(0, { timeout: 30_000 })
		await page.reload()
		await search(page, `${RUN} Test B.V. delete`)
		await expect(
			rows(page).filter({ hasText: `${RUN} Test B.V. delete` }),
		).toHaveCount(0, { timeout: 30_000 })
	})
})
