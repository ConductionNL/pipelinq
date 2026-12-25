/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New client dialog: what it checks on each field's format, that a client
 * cannot be saved without a type, and that a client saved with every field
 * filled in keeps them all.
 *
 *   @e2e client-management::validate-email-format
 *   @e2e client-management::validate-telephone-format
 *   @e2e client-management::validate-website-url-format
 *   @e2e client-management::fail-to-create-a-client-without-required-type
 *   @e2e client-management::create-an-organization-client-with-full-fields
 *
 * The forms are filled on the page; what was saved is read back from
 * OpenRegister's object API, and every client made is removed afterwards.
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
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: string[] = []

/**
 * The clients whose name is exactly this one.
 *
 * @param name The name.
 * @return The matching clients.
 */
async function clientsNamed(name: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/client`, {
		params: { name, _limit: '50' },
	})
	expect(response.ok(), `reading clients: ${response.status()}`).toBeTruthy()
	const results = ((await response.json()).results ?? []) as Array<
		Record<string, unknown>
	>
	return results.filter((row) => row.name === name)
}

/**
 * Open the New client dialog on the clients list.
 *
 * @param page The page.
 * @return The dialog.
 */
async function newClient(page: Page): Promise<Locator> {
	await gotoAppRoute(page, '/clients')
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await page.getByRole('button', { name: /^(Add Client|New client)$/ }).click()
	const dialog = page.getByRole('dialog', { name: 'New client' })
	await expect(dialog.locator('#client-board-name')).toBeVisible({
		timeout: 30_000,
	})
	return dialog
}

/**
 * Type a value into a field and say whether the field's format error shows.
 *
 * @param dialog The New client dialog.
 * @param field The input.
 * @param value What to type.
 * @param error The error text the field shows when the value is refused.
 */
async function expectRefused(
	dialog: Locator,
	field: Locator,
	value: string,
	error: string,
): Promise<void> {
	await field.fill(value)
	await expect(
		dialog.getByText(error, { exact: true }),
		`"${value}" is refused`,
	).toBeVisible({ timeout: 10_000 })
	await expect(
		dialog.getByTestId('client-form-save'),
		`Save is off while "${value}" stands`,
	).toBeDisabled()
}

/**
 * Type a value into a field and check that it is taken without an error.
 *
 * @param dialog The New client dialog.
 * @param field The input.
 * @param value What to type.
 * @param error The error text the field would show.
 */
async function expectAccepted(
	dialog: Locator,
	field: Locator,
	value: string,
	error: string,
): Promise<void> {
	await field.fill(value)
	await expect(
		dialog.getByText(error, { exact: true }),
		`"${value}" is accepted`,
	).toHaveCount(0, { timeout: 10_000 })
	await expect(
		dialog.getByTestId('client-form-save'),
		`Save is on with "${value}"`,
	).toBeEnabled()
}

test.describe('the New client dialog checks formats and the type', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await api.delete(`${OR}/client/${id}`).catch(() => undefined)
		}
		await api.dispose()
	})

	test('an e-mail address that is not one is refused, a real one is taken', async ({
		page,
	}) => {
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(`${RUN} Email check`)
		const email = dialog.locator('#client-board-email')

		await expectRefused(dialog, email, 'not-an-email', 'Invalid email format')
		await expectAccepted(
			dialog,
			email,
			'info@gemeente-utrecht.nl',
			'Invalid email format',
		)
		await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 15_000 })
		expect(
			await clientsNamed(`${RUN} Email check`),
			'cancel saved nothing',
		).toHaveLength(0)
	})

	test('international and Dutch telephone formats are taken, letters and two digits are refused', async ({
		page,
	}) => {
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(`${RUN} Phone check`)
		const phone = dialog.locator('#client-board-phone')

		for (const good of ['+31 30 286 0000', '+31302860000', '030-286 0000']) {
			await expectAccepted(dialog, phone, good, 'Invalid phone format')
		}
		for (const bad of ['abc', '12']) {
			await expectRefused(dialog, phone, bad, 'Invalid phone format')
		}
	})

	test('a website that is not a URL is refused, http and https addresses are taken', async ({
		page,
	}) => {
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(`${RUN} Website check`)
		const website = dialog.locator('#client-board-website')

		await expectRefused(dialog, website, 'not a url', 'Invalid URL format')
		await expectAccepted(
			dialog,
			website,
			'https://www.utrecht.nl',
			'Invalid URL format',
		)
		await expectAccepted(dialog, website, 'http://acme.nl', 'Invalid URL format')
	})

	test('a client with a name but no type cannot be saved until a type is chosen', async ({
		page,
	}) => {
		const name = `${RUN} Jan de Vries`
		const dialog = await newClient(page)
		const person = dialog.getByRole('radio', { name: 'Person', exact: true })
		const organisation = dialog.getByRole('radio', {
			name: 'Organisation',
			exact: true,
		})
		await expect(person).not.toBeChecked()
		await expect(organisation).not.toBeChecked()
		await dialog.locator('#client-board-name').fill(name)

		// Without a type there is nothing to save; the only types offered are
		// person and organisation.
		const save = dialog.getByTestId('client-form-save')
		await expect(save).toBeDisabled()
		await expect(
			dialog.getByRole('group', { name: 'Type' }).getByRole('radio'),
		).toHaveCount(2)
		expect(await clientsNamed(name), 'nothing was saved').toHaveLength(0)

		await person.check({ force: true })
		await expect(save).toBeEnabled()
		await save.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })
		const [client] = await clientsNamed(name)
		expect(client, 'saved once a type was chosen').toBeTruthy()
		made.push(
			String(client.id ?? (client['@self'] as Record<string, unknown>)?.id),
		)
		expect(client.type).toBe('person')
	})

	test('an organisation saved with every field filled in keeps them all, its KvK number included', async ({
		page,
	}) => {
		const name = `${RUN} Gemeente Utrecht`
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(name)
		await dialog.locator('#client-board-email').fill('info@utrecht.nl')
		await dialog.locator('#client-board-phone').fill('+31 30 286 0000')
		await dialog
			.locator('#client-board-address')
			.fill('Stadsplateau 1, 3521 AZ Utrecht')
		await dialog.locator('#client-board-website').fill('https://www.utrecht.nl')
		await dialog.getByTestId('client-form-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [client] = await clientsNamed(name)
		expect(client, 'the client was created').toBeTruthy()
		const id = String(
			client.id ?? (client['@self'] as Record<string, unknown>)?.id,
		)
		made.push(id)
		expect(client.type).toBe('organization')
		expect(client.email).toBe('info@utrecht.nl')
		expect(client.phone ?? client.telephone).toBe('+31 30 286 0000')
		expect(client.address).toBe('Stadsplateau 1, 3521 AZ Utrecht')
		expect(client.website).toBe('https://www.utrecht.nl')

		// The KvK number is set on the client's Edit dialog and kept.
		await gotoAppRoute(page, `/clients/${id}`)
		await page
			.locator('#content-vue')
			.getByRole('button', { name: 'Edit', exact: true })
			.first()
			.click()
		const edit = page.getByRole('dialog', { name: 'Edit' })
		const kvk = edit.getByRole('textbox', { name: /^KvK number/ })
		await expect(kvk).toBeVisible({ timeout: 30_000 })
		await kvk.fill('12345678')
		await edit.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(edit).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(
				async () =>
					(await (await api.get(`${OR}/client/${id}`)).json()).kvkNumber,
				{ timeout: 15_000 },
			)
			.toBe('12345678')
		const saved = await (await api.get(`${OR}/client/${id}`)).json()
		expect(saved.email, 'the edit kept the e-mail address').toBe(
			'info@utrecht.nl',
		)
		expect(saved.website, 'the edit kept the website').toBe(
			'https://www.utrecht.nl',
		)
	})
})
