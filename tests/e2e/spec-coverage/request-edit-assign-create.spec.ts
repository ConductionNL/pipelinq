/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Changing, handing over and creating a request in the browser
 * (request-management): the Edit dialog on a request's page stores the
 * description, category and channel; the handler field picks a colleague and
 * hands the request to another one; the New request dialog will not create a
 * request without a subject, and stores priority, channel and category.
 *
 * The handlers are real Nextcloud accounts: Jan de Vries (jan) and Maria van
 * Dijk (maria), created by the test's own setup when the instance lets the
 * page do that (admin), so no demo data is needed. Requests made here are
 * removed afterwards.
 *
 * @e2e request-management::update-request-fields
 * @e2e request-management::assign-a-request-to-a-user
 * @e2e request-management::reassign-a-request
 * @e2e request-management::validation-title-is-required
 * @e2e request-management::create-a-request-with-all-optional-fields
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute, navClick, openApp } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const stamp = `re${Date.now().toString(36)}`
const made: string[] = []

/** One JSON call issued from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	path: string,
	body?: unknown,
): Promise<{ status: number; json: any; text: string }> {
	return await page.evaluate(
		async ({ method, path, body }) => {
			const res = await fetch(path, {
				method,
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let json: any = null
			try {
				json = text ? JSON.parse(text) : null
			} catch {
				/* not JSON */
			}
			return { status: res.status, json, text: text.slice(0, 600) }
		},
		{ method, path, body },
	)
}

/** Make sure a Nextcloud account exists with this display name (admin's provisioning API). */
async function ensureUser(
	page: Page,
	uid: string,
	displayName: string,
): Promise<void> {
	const found = await api(
		page,
		'GET',
		`/ocs/v2.php/cloud/users/${uid}?format=json`,
	)
	if (found.status !== 200) {
		const res = await page.evaluate(
			async ({ uid, displayName }) => {
				const body = new URLSearchParams({
					userid: uid,
					password: `Pq-${uid}-e2e-Passw0rd!`,
					displayName,
				})
				const r = await fetch('/ocs/v2.php/cloud/users?format=json', {
					method: 'POST',
					headers: {
						requesttoken: (window as any).OC?.requestToken || '',
						'OCS-APIREQUEST': 'true',
					},
					body,
				})
				return r.status
			},
			{ uid, displayName },
		)
		expect(res).toBe(200)
	}
}

test.beforeAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	await ensureUser(page, 'jan', 'Jan de Vries')
	await ensureUser(page, 'maria', 'Maria van Dijk')
	await page.close()
})

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await openApp(page)
	for (const id of made) {
		await api(page, 'DELETE', `${OR}/ticket/${id}`)
	}
	await page.close()
})

/** Make a request ticket (it starts in "new") and remember it for the clean-up. */
async function makeRequest(
	page: Page,
	fields: Record<string, unknown>,
): Promise<string> {
	const res = await api(page, 'POST', `${OR}/ticket`, {
		ticketType: 'request',
		...fields,
	})
	expect(res.status, res.text).toBeLessThan(300)
	const id = String(res.json?.id || res.json?.['@self']?.id || res.json?.uuid)
	made.push(id)
	return id
}

/** The stored ticket, read back from the register. */
async function stored(page: Page, id: string): Promise<any> {
	const res = await api(page, 'GET', `${OR}/ticket/${id}`)
	expect(res.status, res.text).toBe(200)
	return res.json
}

/** The ticket details card on a ticket's page. */
function details(page: Page): Locator {
	return page.locator('#content-vue')
}

/** The shown value of one field: its "<value> Edit <Label>" button. */
function fieldButton(page: Page, label: string): Locator {
	return details(page).getByRole('button', { name: new RegExp(`Edit ${label}$`) })
}

/** Pick a colleague in the handler field, in place, and save it. */
async function pickHandler(
	page: Page,
	search: string,
	shown: string,
): Promise<void> {
	await fieldButton(page, 'Assignee').click()
	const box = details(page).getByRole('combobox').first()
	await box.click()
	await page.keyboard.type(search)
	await page.getByRole('option').filter({ hasText: shown }).first().click()
	const save = details(page).locator('button:has(.check-icon)').first()
	if (await save.isVisible().catch(() => false)) {
		await save.click()
	}
}

test('the Edit dialog stores a new description, category and channel', async ({
	page,
}) => {
	await openApp(page)
	const id = await makeRequest(page, {
		title: `Website redesign ${stamp}`,
		description: 'Eerste versie',
		assignee: 'admin',
	})
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(
		page.getByRole('heading', { name: `Website redesign ${stamp}` }).first(),
	).toBeVisible({ timeout: 20000 })

	await page
		.locator('main')
		.getByRole('button', { name: 'Edit', exact: true })
		.click()
	const dialog = page.getByRole('dialog', { name: 'Edit' })
	await expect(dialog).toBeVisible()
	await dialog
		.getByRole('textbox', { name: 'Description (optional)' })
		.fill(`Client wants a full redesign ${stamp}`)
	await dialog
		.getByRole('textbox', { name: 'Category (optional)' })
		.fill('IT Services')
	await dialog.getByRole('textbox', { name: 'Channel (optional)' }).fill('email')
	await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
	await expect(dialog).toBeHidden({ timeout: 15000 })

	await expect
		.poll(
			async () => {
				const t = await stored(page, id)
				return [t.description, t.category, t.channel, t.status]
			},
			{ timeout: 15000 },
		)
		.toEqual([
			`Client wants a full redesign ${stamp}`,
			'IT Services',
			'email',
			'new',
		])

	// The page shows the stored values after a fresh load.
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Description')).toHaveText(
		`Client wants a full redesign ${stamp}`,
		{ timeout: 20000 },
	)
	await expect(fieldButton(page, 'Category')).toHaveText('IT Services')
})

test('the handler field assigns a request to Jan and hands it on to Maria', async ({
	page,
}) => {
	await openApp(page)
	const id = await makeRequest(page, { title: `Omgevingsvergunning ${stamp}` })
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(
		page.getByRole('heading', { name: `Omgevingsvergunning ${stamp}` }).first(),
	).toBeVisible({ timeout: 20000 })

	// assign-a-request-to-a-user: the picker stores Jan's user id.
	await page
		.locator('main')
		.getByRole('button', { name: 'Edit', exact: true })
		.click()
	const dialog = page.getByRole('dialog', { name: 'Edit' })
	const box = dialog.getByRole('combobox', { name: 'Assignee (optional)' })
	await box.click()
	await page.keyboard.type('Jan')
	await page
		.getByRole('option')
		.filter({ hasText: 'Jan de Vries' })
		.first()
		.click()
	await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
	await expect(dialog).toBeHidden({ timeout: 15000 })
	await expect
		.poll(async () => (await stored(page, id)).assignee ?? null, {
			timeout: 15000,
		})
		.toBe('jan')
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Assignee')).toContainText('Jan de Vries', {
		timeout: 20000,
	})

	// reassign-a-request: in place on the details, Jan -> Maria.
	await pickHandler(page, 'Maria', 'Maria van Dijk')
	await expect
		.poll(async () => (await stored(page, id)).assignee ?? null, {
			timeout: 15000,
		})
		.toBe('maria')
	await gotoAppRoute(page, `/tickets/${id}`)
	await expect(fieldButton(page, 'Assignee')).toContainText('Maria van Dijk', {
		timeout: 20000,
	})
})

/** Pick an option in one of the New request dialog's selects; returns its shown label. */
async function pick(
	page: Page,
	dialog: Locator,
	name: string,
	option?: RegExp,
): Promise<string> {
	await dialog.getByRole('combobox', { name }).click()
	const options = page.getByRole('option')
	const choice = option
		? options.filter({ hasText: option }).first()
		: options.first()
	await expect(choice).toBeVisible({ timeout: 10000 })
	const label = (await choice.innerText()).trim()
	await choice.click()
	return label
}

test('the New request dialog needs a subject, and stores priority, channel and category with it', async ({
	page,
}) => {
	await openApp(page)
	await navClick(page, 'All tickets', /\/tickets/)
	await page.locator('main').getByRole('button', { name: 'New request' }).click()
	const dialog = page.getByRole('dialog', { name: 'New customer ticket' })
	await expect(dialog).toBeVisible({ timeout: 15000 })
	const create = dialog.getByRole('button', { name: 'Create request' })

	// validation-title-is-required: without a subject nothing can be created,
	// also not with only spaces.
	await dialog
		.getByRole('textbox', { name: 'What does the customer ask?' })
		.fill(`Client wants a full redesign ${stamp}`)
	await expect(create).toBeDisabled()
	await dialog.getByRole('textbox', { name: 'Subject' }).fill('   ')
	await expect(create).toBeDisabled()

	// create-a-request-with-all-optional-fields.
	const subject = `Website redesign inquiry ${stamp}`
	await dialog.getByRole('textbox', { name: 'Subject' }).fill(subject)
	await pick(page, dialog, 'Priority', /^\s*High\s*$/)
	await pick(page, dialog, 'Channel', /mail/i)
	const category = await pick(page, dialog, 'Category')
	await dialog
		.getByRole('checkbox', { name: 'Open after creating' })
		.uncheck({ force: true })
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 20000 })

	let saved: any = null
	await expect
		.poll(
			async () => {
				const list = await api(
					page,
					'GET',
					`${OR}/ticket?_search=${encodeURIComponent(subject)}`,
				)
				saved =
					(list.json?.results ?? []).find((t: any) => t.title === subject)
					?? null
				return saved !== null
			},
			{ timeout: 20000 },
		)
		.toBe(true)
	made.push(String(saved.id ?? saved['@self']?.id))
	expect(saved.ticketType).toBe('request')
	expect(saved.status).toBe('new')
	expect(saved.description).toBe(`Client wants a full redesign ${stamp}`)
	expect(saved.priority).toBe('high')
	expect(String(saved.channel)).toMatch(/mail/i)
	expect(String(saved.category ?? '')).not.toBe('')
	expect(category).not.toBe('')
})
