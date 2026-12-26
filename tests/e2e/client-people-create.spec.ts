/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A person client made in the New client dialog and a contact person made for
 * an organisation in the Add Contact dialog.
 *
 *   @e2e client-management::create-a-person-client-with-minimal-fields
 *   @e2e client-management::create-a-contact-person-for-an-organization
 *
 * Clients and contact persons are removed through OpenRegister's object API
 * afterwards; the forms and lists are driven on the page.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
	openDetailTab,
	openIndexSearch,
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
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * The objects of a schema whose field holds a value; each one is queued for
 * the clean-up.
 *
 * @param schema The schema slug.
 * @param field The field.
 * @param value The value.
 * @return The matching objects.
 */
async function find(
	schema: string,
	field: string,
	value: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/${schema}`, {
		params: { [field]: value, _limit: '10' },
	})
	expect(response.ok()).toBeTruthy()
	const rows = (
		((await response.json()).results ?? []) as Array<Record<string, unknown>>
	).filter((row) => row[field] === value)
	for (const row of rows) {
		made.push({
			schema,
			id: String(row.id ?? (row['@self'] as Record<string, unknown>)?.id),
		})
	}
	return rows
}

/**
 * Open the Add Contact dialog and choose the client for it.
 *
 * @param page The page.
 * @param clientName The client's full name.
 * @return The dialog.
 */
async function newContact(page: Page, clientName: string): Promise<Locator> {
	await gotoAppRoute(page, '/contacts')
	await page.getByRole('button', { name: 'Add Contact' }).click()
	const dialog = page.getByRole('dialog', { name: 'Create Contact' })
	await expect(
		dialog.getByRole('textbox', { name: 'Name', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	const picker = dialog.getByRole('combobox', { name: /^Client/ })
	await picker.click()
	await picker.fill(clientName)
	await page.getByRole('option').filter({ hasText: clientName }).first().click()
	return dialog
}

test.describe('making a person client and a contact person', () => {
	test.describe.configure({ timeout: 180_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}
		await api.dispose()
	})

	test('a person client saved with a name and the person type is stored and is in the list at once', async ({
		page,
	}) => {
		const name = `${RUN} Jan de Vries`
		await gotoAppRoute(page, '/clients')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page
			.getByRole('button', {
				name: /^(Add Client|Klant toevoegen|New client|Nieuwe klant)$/,
			})
			.click()
		const dialog = page
			.getByTestId('client-form')
			.locator('xpath=ancestor-or-self::*[@role="dialog"]')
			.first()
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog
			.getByRole('radio', { name: 'Person', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(name)
		await dialog.getByTestId('client-form-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [client] = await find('client', 'name', name)
		expect(client, 'the client was created').toBeTruthy()
		expect(client.type).toBe('person')
		expect(client.name).toBe(name)

		// The client is in the list without a reload.
		await gotoAppRoute(page, '/clients')
		const field = await openIndexSearch(page)
		await field.fill(name)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: name })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText(/Person/i)
	})

	test("a contact person made for an organisation keeps its client, role and e-mail and is under the client's contact persons", async ({
		page,
	}) => {
		const clientName = `${RUN} Gemeente Utrecht`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-cpc-${RUN}-org`,
		})
		const name = `${RUN} Jan Jansen`
		const dialog = await newContact(page, clientName)
		await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(name)
		await dialog.getByRole('textbox', { name: /^Role/ }).fill('Projectleider')
		await dialog
			.getByRole('textbox', { name: /^Email/ })
			.fill(`j.jansen.${RUN}@utrecht.nl`)
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const [contact] = await find('contact', 'name', name)
		expect(contact, 'the contact person was created').toBeTruthy()
		expect(contact.client).toBe(clientId)
		expect(contact.role).toBe('Projectleider')
		expect(contact.email).toBe(`j.jansen.${RUN}@utrecht.nl`)

		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await openDetailTab(page, /^Contact persons/, 60_000)
		const panel = page.getByRole('tabpanel', { name: /^Contact persons/ })
		await expect(panel).toContainText(name, { timeout: 30_000 })
		await expect(panel).toContainText('Projectleider')
	})
})
