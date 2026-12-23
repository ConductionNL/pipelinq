/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task worked from its page and its list (board PqTask, PqTasks): the
 * "Finish this task" card logs an attempt or finishes an open or in-progress
 * callback in one click, Plan a callback offers the task kinds in words and
 * keeps a callback number that the task page then offers to call, and a
 * Dutch reader sees the task list's kind, status and priority in words.
 *
 *   @e2e callback-management::an-attempt-without-an-answer
 *   @e2e callback-management::finishing-an-open-task
 *   @e2e callback-management::finishing
 *   @e2e callback-management::creating-a-task
 *   @e2e callback-management::create-callback-with-phone-number-override
 *   @e2e callback-management::the-task-list
 *   @e2e callback-management::view-callback-attempt-history
 *   @e2e callback-management::create-follow-up-task-without-client
 *   @e2e callback-management::select-group-assignment
 *   @e2e callback-management::create-callback-assigned-to-group
 *   @e2e callback-management::select-user-assignment
 *   @e2e callback-management::claim-group-task
 *
 * Tasks are made through the OpenRegister API (or on the page) with a subject
 * unique to the run. crmTask is an archival schema, so OpenRegister refuses to
 * delete them (403 SCHEMA_ARCHIVAL_IMMUTABLE): the clean-up tries, and the
 * retention job removes them later. The Dutch reader is the admin, switched to
 * Dutch for one test.
 *
 * @spec openspec/specs/callback-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const TASKS = '/index.php/apps/openregister/api/objects/pipelinq/crmTask'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
const made: string[] = []

/**
 * Make one task and remember it for the clean-up.
 *
 * @param data The task.
 * @return The new task's id.
 */
async function makeTask(data: Record<string, unknown>): Promise<string> {
	const response = await api.post(TASKS, { data })
	expect(
		response.ok(),
		`creating a task: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push(id)
	return id
}

/**
 * Move a task to in progress the way the page does, through the lifecycle's claim.
 *
 * @param id The task's id.
 */
async function claim(id: string): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action: 'claim' } },
	)
	expect(
		response.ok(),
		`claiming task ${id}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
}

/**
 * Read a task back as OpenRegister keeps it.
 *
 * @param id The task's id.
 * @return The task.
 */
async function readTask(id: string): Promise<Record<string, any>> {
	const response = await api.get(`${TASKS}/${id}`)
	expect(response.ok(), `reading task ${id}: ${response.status()}`).toBeTruthy()
	return await response.json()
}

/**
 * The "Finish this task" card on a task page.
 *
 * @param page The page.
 */
function finishCard(page: Page) {
	return page.getByRole('region', {
		name: /^(Finish this task|Deze taak afronden)$/,
	})
}

/**
 * Set the signed-in admin's language.
 *
 * @param value nl or en.
 */
async function speak(value: 'nl' | 'en'): Promise<void> {
	// One call each way: Nextcloud rate-limits edits of a user's settings.
	const response = await api.put(`/ocs/v2.php/cloud/users/${ADMIN.username}`, {
		form: { key: 'language', value },
	})
	expect(
		response.ok(),
		`setting the language to ${value}: ${response.status()}`,
	).toBeTruthy()
}

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: ADMIN,
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true', Accept: 'application/json' },
	})
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${TASKS}/${id}`)
	}
	await api.dispose()
})

test('an attempt without an answer is added to the attempt log and the card says so', async ({
	page,
}) => {
	const id = await makeTask({
		type: 'callbackRequest',
		subject: `Geen gehoor ${RUN}`,
		status: 'open',
		priority: 'normal',
		callbackPhoneNumber: '+31 6 12345678',
	})

	await gotoAppRoute(page, `/tasks/${id}`)
	const card = finishCard(page)
	await expect(card).toBeVisible({ timeout: 20000 })
	await card.getByRole('textbox').fill('Geen gehoor, voicemail ingesproken')
	await card
		.getByRole('button', { name: /^(Log attempt|Poging vastleggen)$/ })
		.click()
	await expect(card).toContainText(/Attempt logged\.|Poging vastgelegd\./, {
		timeout: 20000,
	})

	const task = await readTask(id)
	expect(
		Array.isArray(task.attempts),
		JSON.stringify(task).slice(0, 400),
	).toBeTruthy()
	expect(task.attempts).toHaveLength(1)
	expect(JSON.stringify(task.attempts[0])).toContain(
		'Geen gehoor, voicemail ingesproken',
	)
	// An attempt does not finish the task.
	expect(task.status).not.toBe('completed')
})

test('finishing an open task claims and completes it with the result in one click', async ({
	page,
}) => {
	const id = await makeTask({
		type: 'callbackRequest',
		subject: `Open afronden ${RUN}`,
		status: 'open',
		priority: 'normal',
	})

	await gotoAppRoute(page, `/tasks/${id}`)
	const card = finishCard(page)
	await expect(card).toBeVisible({ timeout: 20000 })
	await card.getByRole('textbox').fill('Burger geinformeerd over doorlooptijd')
	await card.getByRole('button', { name: /^(Finish|Afronden)$/ }).click()

	await expect
		.poll(async () => (await readTask(id)).status, { timeout: 20000 })
		.toBe('completed')
	const task = await readTask(id)
	expect(task.resultText).toBe('Burger geinformeerd over doorlooptijd')
	expect(task.completedAt).toBeTruthy()
})

test('finishing a task in progress completes it and the card leaves the page', async ({
	page,
}) => {
	const id = await makeTask({
		type: 'callbackRequest',
		subject: `Bezig afronden ${RUN}`,
		status: 'open',
		priority: 'high',
	})
	await claim(id)
	expect((await readTask(id)).status).toBe('in_progress')

	await gotoAppRoute(page, `/tasks/${id}`)
	const card = finishCard(page)
	await expect(card).toBeVisible({ timeout: 20000 })
	await card.getByRole('textbox').fill('Teruggebeld, vraag beantwoord')
	await card.getByRole('button', { name: /^(Finish|Afronden)$/ }).click()

	await expect(
		page.getByRole('heading', {
			name: /^(Finish this task|Deze taak afronden)$/,
		}),
	).toHaveCount(0, { timeout: 20000 })
	const task = await readTask(id)
	expect(task.status).toBe('completed')
	expect(task.resultText).toBe('Teruggebeld, vraag beantwoord')
	// The page's status pill follows.
	await expect(page.getByRole('main')).toContainText(/Completed|Afgerond/)
})

test('Plan a callback names the task kinds in words and keeps the callback number the task page offers', async ({
	page,
}) => {
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 20000 })

	// Creating a task: the Type list reads in words, never the stored codes.
	const type = dialog.getByRole('combobox', { name: /^(Type|Soort)$/ })
	await expect(type).toBeVisible()
	await type.click()
	const options = page.getByRole('option')
	await expect(
		options.filter({ hasText: /^\s*(Callback request|Terugbelverzoek)\s*$/ }),
	).toHaveCount(1)
	await expect(
		options.filter({ hasText: /^\s*(Follow-up task|Opvolgtaak)\s*$/ }),
	).toHaveCount(1)
	await expect(
		options.filter({ hasText: /^\s*(Information request|Informatievraag)\s*$/ }),
	).toHaveCount(1)
	await expect(page.getByRole('listbox')).not.toContainText(
		/callbackRequest|followUpTask|informationRequest/,
	)
	await page.keyboard.press('Escape')

	// A callback number different from any client's.
	const subject = `Terugbellen over status vergunning ${RUN}`
	await dialog
		.getByLabel(/^(Subject|Onderwerp)/)
		.first()
		.fill(subject)
	await dialog
		.getByLabel(/^(Callback number|Callback phone number|Terugbelnummer)/i)
		.first()
		.fill('+31 6 98765432')
	await dialog
		.getByRole('button', { name: /^(Create|Save|Aanmaken|Opslaan|Plan)/ })
		.last()
		.click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	const found = await api.get(
		`${TASKS}?subject=${encodeURIComponent(subject)}&_limit=5`,
	)
	const task = ((await found.json()).results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, 'the planned callback is kept').toBeTruthy()
	const id = String(task.id ?? task['@self']?.id ?? task.uuid)
	made.push(id)
	expect(task.callbackPhoneNumber).toBe('+31 6 98765432')
	expect(task.type).toBe('callbackRequest')
	expect(task.status ?? 'open').toBe('open')

	// The backoffice agent sees that number up front, as the call to make.
	await gotoAppRoute(page, `/tasks/${id}`)
	await expect(
		page
			.getByRole('main')
			.getByText(/(Call|Bel) \+31 6 98765432/)
			.first(),
	).toBeVisible({ timeout: 20000 })
})

/**
 * Open Plan a callback, fill the subject, and return the dialog.
 *
 * @param page The page.
 * @param subject The task's subject.
 */
async function planDialog(page: Page, subject: string) {
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelafspraak plannen/ })
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 20000 })
	await dialog
		.getByLabel(/^(Subject|Onderwerp)/)
		.first()
		.fill(subject)
	return dialog
}

/**
 * Pick an option in one of the dialog's selects.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @param label The select's label.
 * @param option The option's text.
 * @param search Text to type first, for a select that searches.
 */
async function pick(
	page: Page,
	dialog: ReturnType<Page['getByRole']>,
	label: RegExp,
	option: RegExp,
	search?: string,
): Promise<void> {
	const select = dialog.getByRole('combobox', { name: label })
	await select.click()
	if (search) {
		await page.keyboard.type(search)
	}
	await page.getByRole('option', { name: option }).first().click()
}

/**
 * Save the dialog and read back the task it made.
 *
 * @param page The page.
 * @param dialog The dialog.
 * @param subject The task's subject.
 * @return The kept task.
 */
async function saveAndRead(
	page: Page,
	dialog: ReturnType<Page['getByRole']>,
	subject: string,
): Promise<Record<string, any>> {
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })
	const found = await api.get(
		`${TASKS}?subject=${encodeURIComponent(subject)}&_limit=5`,
	)
	const task = ((await found.json()).results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, `the task "${subject}" is kept`).toBeTruthy()
	made.push(String(task.id ?? task['@self']?.id ?? task.uuid))
	return task
}

test('a follow-up task without a client is planned', async ({ page }) => {
	const subject = `Gat in de weg melden ${RUN}`
	const dialog = await planDialog(page, subject)
	await pick(page, dialog, /^(Type|Soort)$/, /^(Follow-up task|Opvolgtaak)$/)
	const task = await saveAndRead(page, dialog, subject)
	expect(task.type).toBe('followUpTask')
	expect(task.clientId ?? null).toBeNull()
})

test('a callback assigned to a group keeps the group and no colleague, and shows under Team', async ({
	page,
}) => {
	const subject = `Terugbellen voor de afdeling ${RUN}`
	const dialog = await planDialog(page, subject)
	await pick(page, dialog, /^(Group|Groep)/, /sales/i, 'sales')
	const task = await saveAndRead(page, dialog, subject)
	expect(task.assigneeGroupId).toBe('sales')
	expect(task.assigneeUserId ?? null).toBeNull()

	// The team inbox: the Team lens lists it.
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('group', { name: /Quick filters|Snelfilters/ })
		.getByRole('button', { name: /^(Team|Team)\b/ })
		.click()
	await page
		.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
		.fill(subject)
	await expect(page.locator('tbody tr', { hasText: subject })).toBeVisible({
		timeout: 20000,
	})
})

test('a task assigned to a colleague keeps the colleague and no group', async ({
	page,
}) => {
	const subject = `Terugbellen door een collega ${RUN}`
	const dialog = await planDialog(page, subject)
	await pick(
		page,
		dialog,
		/^(Assignee|Behandelaar|Toegewezen aan)/,
		/admin/i,
		'admin',
	)
	const task = await saveAndRead(page, dialog, subject)
	expect(task.assigneeUserId).toBe(ADMIN.username)
	expect(task.assigneeGroupId ?? null).toBeNull()
})

test("claiming a group task makes it the claimer's and moves it to their own list", async ({
	page,
}) => {
	// The admin is a member of the group "admin".
	const subject = `Oppakken uit de groep ${RUN}`
	const id = await makeTask({
		type: 'callbackRequest',
		subject,
		status: 'open',
		priority: 'normal',
		assigneeGroupId: 'admin',
	})

	await gotoAppRoute(page, `/tasks/${id}`)
	await page.getByRole('button', { name: /^(More|Meer)$/ }).click()
	await page
		.getByRole('menuitem', { name: /^(Claim|Oppakken|In behandeling nemen)$/ })
		.click()

	await expect
		.poll(async () => (await readTask(id)).status, { timeout: 20000 })
		.toBe('in_progress')
	const task = await readTask(id)
	expect(task.assigneeUserId).toBe(ADMIN.username)
	expect(task.assigneeGroupId ?? null).toBeNull()

	// It is now in the claimer's own list (Mine), no longer unassigned.
	await gotoAppRoute(page, '/tasks')
	const lenses = page.getByRole('group', { name: /Quick filters|Snelfilters/ })
	await lenses.getByRole('button', { name: /^(Mine|Mijn)\b/ }).click()
	await page
		.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
		.fill(subject)
	await expect(page.locator('tbody tr', { hasText: subject })).toBeVisible({
		timeout: 20000,
	})
	await lenses
		.getByRole('button', { name: /^(Unassigned|Niet toegewezen)\b/ })
		.click()
	await expect(page.locator('tbody tr', { hasText: subject })).toHaveCount(0, {
		timeout: 20000,
	})
})

test('the Attempts tab lists the logged attempts in order with their number', async ({
	page,
}) => {
	const id = await makeTask({
		type: 'callbackRequest',
		subject: `Pogingen ${RUN}`,
		status: 'open',
		priority: 'normal',
		callbackPhoneNumber: '+31 6 22223333',
	})
	// Two attempts were logged earlier, the second with a note.
	for (const attempt of [
		{ result: 'Geen gehoor' },
		{ result: 'Voicemail ingesproken', notes: 'Na 17:00 nog eens proberen' },
	]) {
		const logged = await api.post(
			`/index.php/apps/pipelinq/api/callbacks/${id}/attempts`,
			{ data: attempt },
		)
		expect(
			logged.ok(),
			`logging an attempt: ${logged.status()} ${(await logged.text()).slice(0, 200)}`,
		).toBeTruthy()
	}

	await gotoAppRoute(page, `/tasks/${id}`)
	const tab = page.getByRole('tab', { name: /^(Attempts|Pogingen)\s*2$/ })
	await expect(tab).toBeVisible({ timeout: 20000 })
	await tab.click()
	const rows = page.getByRole('tabpanel').locator('tbody tr')
	await expect(rows).toHaveCount(2)
	await expect(rows.nth(0)).toContainText('Geen gehoor')
	await expect(rows.nth(1)).toContainText('Voicemail ingesproken')
	await expect(rows.nth(1)).toContainText('Na 17:00 nog eens proberen')
	// Each row carries the day it was logged.
	const today = new Date().getDate()
	await expect(rows.nth(0)).toContainText(new RegExp(`(?<!\\d)${today}(?!\\d)`))

	// A third attempt from the page itself shows up in the list and the count.
	await page.getByRole('tab', { name: /^(Overview|Overzicht)/ }).click()
	const card = finishCard(page)
	await card.getByRole('textbox').fill('Weer geen gehoor')
	await card
		.getByRole('button', { name: /^(Log attempt|Poging vastleggen)$/ })
		.click()
	await expect(card).toContainText(/Attempt logged\.|Poging vastgelegd\./, {
		timeout: 20000,
	})
	await page.reload()
	await expect(
		page.getByRole('tab', { name: /^(Attempts|Pogingen)\s*3$/ }),
	).toBeVisible({ timeout: 20000 })
})

test('a Dutch reader sees the task list in words', async ({ page }) => {
	test.setTimeout(90000)
	const subject = `Lijstwoorden ${RUN}`
	await claim(
		await makeTask({
			type: 'callbackRequest',
			subject,
			status: 'open',
			priority: 'normal',
		}),
	)

	await speak('nl')
	try {
		await gotoAppRoute(page, '/tasks')
		// Narrow the list to this run's task, so a full list cannot page it away.
		await page
			.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
			.fill(subject)
		const row = page.locator('tbody tr', { hasText: subject })
		await expect(row).toBeVisible({ timeout: 30000 })
		await expect(row).toContainText('Terugbelverzoek')
		await expect(row).toContainText('In behandeling')
		await expect(row).toContainText('Normaal')
		await expect(row).not.toContainText(/callbackRequest|in_progress|\bnormal\b/)
	} finally {
		await speak('en')
	}
})
