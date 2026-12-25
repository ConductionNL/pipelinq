/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the client and contact forms refuse: a KvK number that is not eight
 * digits, and a contact person without a name.
 *
 *   @e2e client-management::validate-kvk-number-format
 *   @e2e client-management::fail-to-create-a-contact-person-without-a-name
 *
 * Clients are made through OpenRegister's object API and removed afterwards;
 * the forms are filled on the page.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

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
 * The objects of a schema whose field holds a value.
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
	return (
		((await response.json()).results ?? []) as Array<Record<string, unknown>>
	).filter((row) => row[field] === value)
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

test.describe('what the client and contact forms refuse', () => {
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

	test('a KvK number that is not eight digits is refused on save and nothing is stored', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await create('client', {
			name: `${RUN} Acme KvK`,
			type: 'organization',
			contactsUid: `e2e-cv-${RUN}-kvk`,
		})

		for (const wrong of ['1234', 'ABCDEFGH']) {
			const dialog = await openEdit(page, id)
			const kvk = dialog.getByRole('textbox', { name: /^KvK number/ })
			await kvk.fill(wrong)
			await dialog.getByRole('button', { name: 'Save', exact: true }).click()
			// The dialog stays open, the field is marked and the error is named
			// beside the field's own rule: eight digits.
			await expect(kvk).toHaveAttribute('aria-invalid', 'true', {
				timeout: 15_000,
			})
			await expect(dialog.getByText(/Invalid format/).first()).toBeVisible()
			await expect(
				dialog.getByText(
					'The eight digit number in the Chamber of Commerce trade register.',
				),
			).toBeVisible()
			await expect(dialog).toBeVisible()
			const response = await api.get(`${OR}/client/${id}`)
			expect(
				(await response.json()).kvkNumber ?? null,
				`${wrong} is not stored`,
			).toBeNull()
			await page.keyboard.press('Escape')
		}

		// Eight digits are taken.
		const dialog = await openEdit(page, id)
		await dialog.getByRole('textbox', { name: /^KvK number/ }).fill('90614233')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await (await api.get(`${OR}/client/${id}`)).json()).kvkNumber,
				{ timeout: 15_000 },
			)
			.toBe('90614233')
	})

	test('a contact person cannot be created without a name, with a client chosen', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		await create('client', {
			name: `${RUN} Gemeente Utrecht Naam`,
			type: 'organization',
			contactsUid: `e2e-cv-${RUN}-utr`,
		})
		const role = `Tester ${RUN}`

		await gotoAppRoute(page, '/contacts')
		await page.getByRole('button', { name: 'Add Contact' }).click()
		const dialog = page.getByRole('dialog', { name: 'Create Contact' })
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toBeVisible({ timeout: 30_000 })
		const picker = dialog.getByRole('combobox', { name: /^Client/ })
		await picker.click()
		await picker.fill(`${RUN} Gemeente Utrecht`)
		await page
			.getByRole('option')
			.filter({ hasText: `${RUN} Gemeente Utrecht Naam` })
			.first()
			.click()
		await dialog.getByRole('textbox', { name: /^Role/ }).fill(role)

		// The name is asked for and Create cannot be used.
		await expect(
			dialog.getByRole('button', { name: 'Fill in: Name' }),
		).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Create', exact: true }),
		).toBeDisabled()
		await dialog.getByRole('button', { name: 'Fill in: Name' }).click()
		await expect(
			dialog.getByRole('textbox', { name: 'Name', exact: true }),
		).toBeFocused()
		await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 15_000 })
		expect(await find('contact', 'role', role)).toHaveLength(0)
	})
})
