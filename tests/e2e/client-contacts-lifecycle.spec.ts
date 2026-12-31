/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The clients and contact persons a user makes and finds through the pages:
 * a person client saved with only a name, the contact list that names each
 * contact's client, and a contact person added to an organisation
 * that then shows on the organisation's page.
 *
 *   @e2e client-management::create-a-person-client-with-minimal-fields
 *   @e2e client-management::list-all-contact-persons
 *   @e2e client-management::create-a-contact-person-for-an-organization
 *
 * Existing clients and contacts are made through OpenRegister's object API;
 * everything is removed again afterwards.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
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
 * The objects of a schema whose field holds a value, remembered for the clean-up.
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
		const id = String(
			row.id ?? (row['@self'] as Record<string, unknown> | undefined)?.id,
		)
		if (!made.some((entry) => entry.id === id)) {
			made.push({ schema, id })
		}
	}
	return rows
}

/**
 * Narrow the open list with its search field.
 *
 * @param page The page.
 * @param term What to search.
 */
async function search(page: Page, term: string): Promise<void> {
	const field = await openIndexSearch(page)
	await field.fill(term)
}

test.describe('clients and contact persons made and found through the pages', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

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

	test('a person client saved with only a name is stored as a person and shows in the client list', async ({
		page,
	}) => {
		const name = `${RUN} Jan de Vries`
		await gotoAppRoute(page, '/clients')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: 'Add Client', exact: true }).click()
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

		// Saving opens the new client's page, which names it and its kind.
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.locator('#content-vue')).toContainText(name)

		// The client is in the list straight away.
		await gotoAppRoute(page, '/clients')
		await search(page, name)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: name })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('Person')
	})

	test('the contact list shows each contact with name, role, client and email and leaves out contacts the search does not match', async ({
		page,
	}) => {
		const clientName = `${RUN} Acme Contacts B.V.`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-ccl-${RUN}-list`,
		})
		await create('contact', {
			name: `${RUN} Petra Jansen`,
			role: 'Inkoper',
			email: `petra.${RUN}@acme.example`,
			client: clientId,
			contactsUid: `e2e-ccl-${RUN}-pj`,
		})
		await create('contact', {
			name: `${RUN} Mark de Groot`,
			role: 'Directeur',
			email: `mark.${RUN}@other.example`,
			contactsUid: `e2e-ccl-${RUN}-mg`,
		})

		await gotoAppRoute(page, '/contacts')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await search(page, `${RUN} Petra`)
		const row = page
			.locator('#content-vue table tbody tr')
			.filter({ hasText: `${RUN} Petra Jansen` })
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row).toContainText('Inkoper')
		await expect(row).toContainText(`petra.${RUN}@acme.example`)
		await expect(row).toContainText(clientName)
		// The search leaves the other contact out.
		await expect(
			page
				.locator('#content-vue table tbody tr')
				.filter({ hasText: `${RUN} Mark de Groot` }),
		).toHaveCount(0)
	})

	test('a contact person added for an organisation is stored with that client and shows on its page', async ({
		page,
	}) => {
		const clientName = `${RUN} Gemeente Utrecht Contacten`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-ccl-${RUN}-utr`,
		})
		const person = `${RUN} Jan Jansen`

		await gotoAppRoute(page, '/contacts')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: 'Add Contact' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create Contact' })
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('textbox', { name: 'Name', exact: true }).fill(person)
		const picker = dialog.getByRole('combobox', { name: /^Client/ })
		await picker.click()
		await picker.fill(clientName)
		// The client itself, not the entry that offers to make a new client with this name.
		const option = page.getByRole('option', { name: clientName, exact: true })
		await expect(option).toBeVisible({ timeout: 30_000 })
		await option.click()
		await dialog.getByRole('textbox', { name: /^Role/ }).fill('Projectleider')
		await dialog.getByRole('button', { name: 'Create', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		const [contact] = await find('contact', 'name', person)
		expect(contact, 'the contact was created').toBeTruthy()
		expect(contact.role).toBe('Projectleider')
		// The stored contact (read by its id, not from the list) points at the client.
		const stored = await (
			await api.get(`${OR}/contact/${String(contact.id)}`)
		).json()
		expect(String(stored.client)).toContain(clientId)

		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 60_000,
		})
		await expect(page.locator('#content-vue')).toContainText(person, {
			timeout: 30_000,
		})
	})
})
