/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New request dialog's contact person is tied to the client:
 *
 *   - the contact picker lists only the contact persons of the chosen client;
 *   - changing the client clears the chosen contact;
 *   - a request without a title is refused on screen.
 *
 * Two clients with one contact person each are made for the run (made through
 * the API, removed afterwards), so every assertion names a person the run
 * knows, not whatever the instance happens to hold.
 *
 *   @e2e request-management::contact-picker-is-filtered-by-selected-client
 *   @e2e request-management::contact-is-cleared-when-client-changes
 *   @e2e request-management::title-must-not-be-empty
 *
 * @spec openspec/specs/request-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { dismissSupportDialog, dismissWalkthrough } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const CLIENT_A = `Utrecht Gemeente ${RUN}`
const CLIENT_B = `Zuidholland Provincie ${RUN}`
const CONTACT_A = `Jan Vries ${RUN}`
const CONTACT_B = `Pieter Dijk ${RUN}`

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Make one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema.
 * @param data The object.
 * @return The new object's id.
 */
async function make(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OBJECTS}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
			'OCS-APIREQUEST': 'true',
			Accept: 'application/json',
		},
	})
	const clientA = await make('client', {
		name: CLIENT_A,
		type: 'organization',
		contactsUid: `e2e-rcl-a-${RUN}`,
	})
	const clientB = await make('client', {
		name: CLIENT_B,
		type: 'organization',
		contactsUid: `e2e-rcl-b-${RUN}`,
	})
	await make('contact', {
		name: CONTACT_A,
		client: clientA,
		contactsUid: `e2e-rcl-ca-${RUN}`,
	})
	await make('contact', {
		name: CONTACT_B,
		client: clientB,
		contactsUid: `e2e-rcl-cb-${RUN}`,
	})
})

test.afterAll(async () => {
	for (const { schema, id } of made.reverse()) {
		await api.delete(`${OBJECTS}/${schema}/${id}`)
	}
	await api.dispose()
})

// Customer Support is a heavy page and two debounced pickers are driven.
test.beforeEach(() => {
	test.slow()
})

/**
 * Open the New request dialog from Customer Support.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openNewRequest(page: Page): Promise<Locator> {
	await page.goto('/apps/pipelinq/werkplek')
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	const button = page.locator('[data-testid="cn-action-new-request"]')
	await expect(button).toBeVisible({ timeout: 20000 })
	await button.click()
	const dialog = page.locator('[data-testid="request-create-dialog"]')
	await expect(dialog).toBeVisible({ timeout: 15000 })
	return dialog
}

/**
 * Choose a client by name in the dialog's client search.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @param name The client's name.
 */
async function chooseClient(
	page: Page,
	dialog: Locator,
	name: string,
): Promise<void> {
	const search = dialog
		.locator('[data-testid="request-form-client-search"] input')
		.first()
	await search.click()
	await search.fill('')
	await search.pressSequentially(name)
	const option = page.getByRole('option').filter({ hasText: name }).first()
	await expect(option).toBeVisible({ timeout: 15000 })
	await option.click()
}

/**
 * Open the contact picker and read the names it offers.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @return The option texts.
 */
async function contactOptions(page: Page, dialog: Locator): Promise<string[]> {
	await dialog
		.locator('[data-testid="request-form-contact"] input')
		.first()
		.click()
	const options = page.locator('.vs__dropdown-menu li')
	await expect(options.first()).toBeVisible({ timeout: 10000 })
	return (await options.allTextContents()).map((text) => text.trim())
}

test('the contact picker lists only the contact persons of the chosen client', async ({
	page,
}) => {
	const dialog = await openNewRequest(page)
	await dialog.getByRole('button', { name: 'More details' }).click()
	const contactField = dialog.locator('[data-testid="request-form-contact"]')
	await expect(contactField).toBeVisible({ timeout: 10000 })

	// No client yet: the picker is off and says why.
	await expect(contactField.locator('.vs--disabled')).toHaveCount(1)
	await expect(
		contactField.getByPlaceholder('Select a client first'),
	).toBeVisible()

	await chooseClient(page, dialog, CLIENT_A)
	await expect(contactField.locator('.vs--disabled')).toHaveCount(0, {
		timeout: 10000,
	})
	await expect
		.poll(async () => (await contactOptions(page, dialog)).join('|'), {
			message: 'the picker must show the contact of the chosen client',
			timeout: 20000,
		})
		.toContain(CONTACT_A)
	const shown = (await contactOptions(page, dialog)).join('|')
	expect(shown, 'a contact of another client must not be offered').not.toContain(
		CONTACT_B,
	)
})

test('changing the client clears the chosen contact and refreshes the picker', async ({
	page,
}) => {
	const dialog = await openNewRequest(page)
	await dialog.getByRole('button', { name: 'More details' }).click()
	const contactField = dialog.locator('[data-testid="request-form-contact"]')
	await expect(contactField).toBeVisible({ timeout: 10000 })

	await chooseClient(page, dialog, CLIENT_A)
	await expect(contactField.locator('.vs--disabled')).toHaveCount(0, {
		timeout: 10000,
	})
	await expect
		.poll(async () => (await contactOptions(page, dialog)).join('|'), {
			timeout: 20000,
		})
		.toContain(CONTACT_A)
	await page
		.locator('.vs__dropdown-menu li')
		.filter({ hasText: CONTACT_A })
		.first()
		.click()
	await expect(
		contactField.locator('.vs__selected').filter({ hasText: CONTACT_A }),
		'the contact is chosen',
	).toBeVisible({ timeout: 10000 })

	await chooseClient(page, dialog, CLIENT_B)

	await expect(
		contactField.locator('.vs__selected').filter({ hasText: CONTACT_A }),
		'the contact of the old client must be cleared',
	).toHaveCount(0, { timeout: 10000 })
	await expect
		.poll(async () => (await contactOptions(page, dialog)).join('|'), {
			message: "the picker must now show the new client's contacts",
			timeout: 20000,
		})
		.toContain(CONTACT_B)
	const shown = (await contactOptions(page, dialog)).join('|')
	expect(shown).not.toContain(CONTACT_A)
})

test('a request without a title is refused with a message', async ({ page }) => {
	const dialog = await openNewRequest(page)
	const save = dialog.locator('[data-testid="request-create-save"]')
	await expect(save, 'nothing can be saved before a title is given').toBeDisabled()

	// Touch the title, then empty it again: the refusal is shown on the field.
	const title = dialog.getByLabel(/^(Title|Subject)/).first()
	await title.fill('x')
	await expect(save).toBeEnabled({ timeout: 10000 })
	await title.fill('')

	await expect(
		dialog.getByText('Title is required').first(),
		'an empty title must be refused on screen',
	).toBeVisible({ timeout: 10000 })
	await expect(
		save,
		'the request cannot be created without a title',
	).toBeDisabled()
})
