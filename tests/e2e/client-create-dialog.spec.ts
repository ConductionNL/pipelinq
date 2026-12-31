/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New client dialog and the records made for a client: a client saved
 * with only its type and name, the possible-duplicate notice on the same name
 * or the same e-mail address (open that client, or save anyway), the notice in
 * the board look in Dutch, and a lead and a request made for a client that
 * then show on the client's page.
 *
 *   @e2e client-management::create-a-client-with-only-required-fields
 *   @e2e client-management::detect-duplicate-by-exact-name-match
 *   @e2e client-management::detect-duplicate-by-email-match
 *   @e2e client-management::board-pqnewcustomer
 *   @e2e client-management::create-a-lead-linked-to-a-client
 *   @e2e client-management::create-a-request-linked-to-a-client
 *
 * The existing clients are made through the OpenRegister API; everything the
 * dialogs create is looked up afterwards and removed with them.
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
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * The objects of one schema whose field holds a value, remembered for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param field The field to filter on.
 * @param value The value it must hold.
 * @return The matching objects.
 */
async function find(
	schema: string,
	field: string,
	value: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/${schema}`, {
		params: { [field]: value, _limit: '50' },
	})
	expect(response.ok(), `reading ${schema}: ${response.status()}`).toBeTruthy()
	const results: Array<Record<string, unknown>> =
		(await response.json()).results ?? []
	for (const result of results) {
		if (!made.some((m) => m.id === String(result.id)))
			made.push({ schema, id: String(result.id) })
	}
	return results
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
	return dialog
}

/**
 * Set the signed-in admin's language and locale.
 *
 * @param value nl or en.
 */
async function speak(value: 'nl' | 'en'): Promise<void> {
	for (const key of ['language', 'locale']) {
		const response = await api.put(`/ocs/v2.php/cloud/users/${ADMIN.username}`, {
			form: { key, value },
		})
		expect(
			response.ok(),
			`setting ${key} to ${value}: ${response.status()}`,
		).toBeTruthy()
	}
}

test.describe('the New client dialog and records made for a client', () => {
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
		await speak('en')
	})

	test.afterAll(async () => {
		await speak('en')
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}
		await api.dispose()
	})

	test('a client saved with only its type and name keeps every optional field empty', async ({
		page,
	}) => {
		const name = `${RUN} Acme B.V.`
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(name)
		await expect(dialog.getByTestId('client-duplicate')).toHaveCount(0)

		const save = dialog.getByTestId('client-form-save')
		await expect(save).toBeEnabled()
		await save.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [client] = await find('client', 'name', name)
		expect(client, 'the client was created').toBeTruthy()
		expect(client.type).toBe('organization')
		for (const field of [
			'email',
			'phone',
			'telephone',
			'address',
			'taxID',
			'website',
			'notes',
		]) {
			expect(client[field] ?? null, `${field} stays empty`).toBeFalsy()
		}
	})

	test('the same name shows a possible-duplicate notice whose link opens the existing client', async ({
		page,
	}) => {
		const name = `${RUN} Gemeente Utrecht`
		const existing = await create('client', {
			name,
			type: 'organization',
			contactsUid: `e2e-ccd-${RUN}-utrecht`,
			email: `info-${RUN}@utrecht.example`,
		})

		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(name)

		const notice = dialog.getByTestId('client-duplicate')
		await expect(notice).toBeVisible({ timeout: 20_000 })
		await expect(notice).toContainText(
			`Possible duplicate: ${name} has the same name`,
		)
		await notice.getByTestId('client-duplicate-open').click()

		await expect(page).toHaveURL(new RegExp(`/clients/${existing}`), {
			timeout: 20_000,
		})
		await expect(page.getByTestId('cn-detail-page')).toContainText(name)
		expect(
			await find('client', 'name', name),
			'nothing new was saved',
		).toHaveLength(1)
	})

	test('the same e-mail address shows a possible-duplicate notice and Save anyway creates the client', async ({
		page,
	}) => {
		const email = `info-${RUN}@acme.example`
		await create('client', {
			name: `${RUN} Acme Holding`,
			type: 'organization',
			contactsUid: `e2e-ccd-${RUN}-acme`,
			email,
		})

		const name = `${RUN} Acme Nederland`
		const dialog = await newClient(page)
		await dialog
			.getByRole('radio', { name: 'Organisation', exact: true })
			.check({ force: true })
		await dialog.locator('#client-board-name').fill(name)
		await dialog.locator('#client-board-email').fill(email)
		await dialog.locator('#client-board-email').blur()

		const notice = dialog.getByTestId('client-duplicate')
		await expect(notice).toBeVisible({ timeout: 20_000 })
		await expect(notice).toContainText(
			`Possible duplicate: ${RUN} Acme Holding has the same email address`,
		)
		await notice.getByTestId('client-duplicate-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [client] = await find('client', 'name', name)
		expect(client, 'Save anyway created the client').toBeTruthy()
		expect(client.email).toBe(email)
		expect(await find('client', 'email', email)).toHaveLength(2)
	})

	test('a lead made for a client stores the client and shows under Leads on the client page', async ({
		page,
	}) => {
		// A person: the Sales tab, which holds the client's Leads list, shows on person clients.
		const clientName = `${RUN} Jan de Vries`
		const clientId = await create('client', {
			name: clientName,
			type: 'person',
			contactsUid: `e2e-ccd-${RUN}-jan`,
		})
		const title = `${RUN} Digital Transformation Project`

		await gotoAppRoute(page, '/leads')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page.getByTestId('cn-index-header-button-add').click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('lead-create-save') })
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await dialog.getByRole('textbox', { name: /^Title/ }).fill(title)
		const clientSelect = dialog.getByTestId('lead-form-client')
		await clientSelect.locator('input').fill(clientName)
		// Wait for the found client itself, not the "create" offer the picker shows while it searches.
		const found = page
			.getByRole('option')
			.filter({ hasText: clientName })
			.filter({ hasNotText: /Create|Aanmaken|Nieuw/ })
		await expect(found.first()).toBeVisible({ timeout: 20_000 })
		await found.first().click()
		await dialog.getByTestId('lead-create-save').click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [lead] = await find('lead', 'title', title)
		expect(lead, 'the lead was created').toBeTruthy()
		expect(lead.client).toBe(clientId)

		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		const tab = page.getByRole('tab', { name: /^Sales/ })
		if (!(await tab.isVisible())) {
			await page.getByTestId('cn-tabs-fit-more').click()
			await page.getByRole('menuitem', { name: 'Sales' }).click()
		} else {
			await tab.click()
		}
		const sales = page.getByRole('tabpanel', { name: /^Sales/ })
		await expect(sales).toContainText('Leads', { timeout: 20_000 })
		await expect(sales).toContainText(title, { timeout: 20_000 })
	})

	test('a request made from a client page stores the client and shows on the client page', async ({
		page,
	}) => {
		const clientName = `${RUN} Provincie Noord-Holland`
		const clientId = await create('client', {
			name: clientName,
			type: 'organization',
			contactsUid: `e2e-ccd-${RUN}-nh`,
		})
		const title = `${RUN} ICT Ondersteuning`

		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await dismissWalkthrough(page)
		await page.getByTestId('cn-detail-page-quick-new-request').click()
		const dialog = page.getByRole('dialog').last()
		await expect(dialog).toBeVisible({ timeout: 20_000 })
		await expect(dialog).toContainText(clientName)
		await dialog
			.getByRole('textbox', { name: /^(Title|Subject|Onderwerp)/ })
			.first()
			.fill(title)
		await dialog
			.getByRole('button', { name: 'Create request', exact: true })
			.click()
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		const [ticket] = await find('ticket', 'title', title)
		expect(ticket, 'the request was created').toBeTruthy()
		expect(ticket.client).toBe(clientId)
		expect(ticket.ticketType).toBe('request')

		await gotoAppRoute(page, `/clients/${clientId}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		await page.getByRole('tab', { name: /^Tickets/ }).click()
		await expect(page.getByRole('tabpanel', { name: /^Tickets/ })).toContainText(
			title,
			{ timeout: 20_000 },
		)
	})

	test('in Dutch the notice is a bordered warning with an icon and offers Die klant openen and Toch opslaan', async ({
		page,
	}) => {
		const email = `info-${RUN}@korenschoof.example`
		await create('client', {
			name: `${RUN} Bakkerij de Korenschoof`,
			type: 'organization',
			contactsUid: `e2e-ccd-${RUN}-koren`,
			email,
		})
		await speak('nl')

		const dialog = await newClient(page)
		await dialog.locator('#client-board-name').fill(`${RUN} Korenschoof Noord`)
		await dialog.locator('#client-board-email').fill(email)
		await dialog.locator('#client-board-email').blur()

		const notice = dialog.getByTestId('client-duplicate')
		await expect(notice).toBeVisible({ timeout: 20_000 })
		await expect(notice).toContainText(`${RUN} Bakkerij de Korenschoof`)
		await expect(notice.getByTestId('client-duplicate-icon')).toBeVisible()
		await expect(notice.getByTestId('client-duplicate-open')).toHaveText(
			'Die klant openen',
		)
		await expect(notice.getByTestId('client-duplicate-save')).toHaveText(
			'Toch opslaan',
		)

		// Bordered on every side, the icon before the title and the links under that line.
		const border = await notice.evaluate((el) => {
			const s = getComputedStyle(el)
			return [
				s.borderTopWidth,
				s.borderRightWidth,
				s.borderBottomWidth,
				s.borderLeftWidth,
			].map((w) => parseFloat(w))
		})
		expect(
			border.every((w) => w >= 1),
			`border widths ${border.join(' ')}`,
		).toBeTruthy()
		const icon = await notice.getByTestId('client-duplicate-icon').boundingBox()
		const open = await notice.getByTestId('client-duplicate-open').boundingBox()
		const title = await notice
			.getByText(new RegExp(`${RUN} Bakkerij de Korenschoof`))
			.first()
			.boundingBox()
		expect(icon!.x, 'the icon stands before the title').toBeLessThan(title!.x)
		expect(open!.y, 'the links sit under the title line').toBeGreaterThan(
			title!.y + title!.height / 2,
		)

		await dialog.getByTestId('client-create-cancel').click()
	})
})
