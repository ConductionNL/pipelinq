/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A task's lifecycle on its page and the task list (boards PqTask, PqTasks):
 * More offers the step that fits the status (Claim on an open group task,
 * Complete on one in progress, Reopen on a finished one), Reopen gives a
 * finished task a new deadline and a "heropend" entry on its attempt log and
 * brings the Finish card back, the Mine lens lists the agent's own tasks
 * deadline first with the overdue one on top, Plan a callback can plan an
 * information request, and a list row names a task's kind, subject, handler,
 * time limit, priority and status, with a red leading edge while it is overdue,
 * and the Kind and Status column filters narrow the list by the words a reader
 * picks, alone and together.
 *
 *   @e2e callback-management::reopen-a-completed-task
 *   @e2e callback-management::personal-task-list
 *   @e2e callback-management::create-information-request-task
 *   @e2e callback-management::task-list-card-layout
 *   @e2e callback-management::filter-tasks-by-type-and-status
 *
 * Tasks are made through the OpenRegister API (or on the page) with a subject
 * unique to the run. crmTask is an archival schema, so OpenRegister refuses to
 * delete them (403 SCHEMA_ARCHIVAL_IMMUTABLE): the clean-up tries, and the
 * retention job removes them later.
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
 * Run one step of the task lifecycle through OpenRegister, as More does.
 *
 * @param id The task's id.
 * @param action claim, complete, expire or reopen.
 */
async function transition(id: string, action: string): Promise<void> {
	const response = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action } },
	)
	expect(
		response.ok(),
		`${action} on task ${id}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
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
 * The items of the page's More menu once it offers a given step. The
 * lifecycle's steps arrive after the page, so the menu is opened again until
 * the step is there.
 *
 * @param page The page.
 * @param step The step the menu must offer.
 * @return The item names.
 */
async function moreItems(page: Page, step: string): Promise<string[]> {
	let names: string[] = []
	await expect
		.poll(
			async () => {
				await page.getByRole('button', { name: /^(More|Meer)$/ }).click()
				const items = page.getByRole('menuitem')
				await expect(items.first()).toBeVisible({ timeout: 10000 })
				names = (await items.allInnerTexts()).map((name) => name.trim())
				await page.keyboard.press('Escape')
				return names
			},
			{ timeout: 20000, intervals: [500, 1000, 2000] },
		)
		.toContain(step)
	return names
}

/**
 * The "Finish this task" card on a task page.
 *
 * @param page The page.
 */
function finishHeading(page: Page) {
	return page.getByRole('heading', {
		name: /^(Finish this task|Deze taak afronden)$/,
	})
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
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${TASKS}/${id}`)
	}
	await api.dispose()
})

test('More offers the step that fits the status, and Reopen gives a finished task a new deadline and a heropend attempt', async ({
	page,
}) => {
	test.setTimeout(90000)
	// An open task for the team: More offers Claim, not Reopen.
	const waiting = await makeTask({
		type: 'callbackRequest',
		subject: `Wacht op de groep ${RUN}`,
		status: 'open',
		priority: 'normal',
		assigneeGroupId: 'admin',
	})
	await gotoAppRoute(page, `/tasks/${waiting}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	let items = await moreItems(page, 'Claim')
	expect(items).toContain('Claim')
	expect(items).not.toContain('Reopen')

	// A task in progress: More offers Complete, the Finish card offers Finish and Log attempt.
	const busy = await makeTask({
		type: 'callbackRequest',
		subject: `Bezig ${RUN}`,
		status: 'open',
		priority: 'normal',
	})
	await transition(busy, 'claim')
	await gotoAppRoute(page, `/tasks/${busy}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	items = await moreItems(page, 'Complete')
	expect(items).toContain('Complete')
	expect(items).not.toContain('Claim')
	expect(items).not.toContain('Reopen')
	await expect(
		page.getByRole('button', { name: /^(Log attempt|Poging vastleggen)$/ }),
	).toBeVisible()

	// A finished task: no Finish card, More offers Reopen.
	const subject = `Heropenen ${RUN}`
	const id = await makeTask({
		type: 'callbackRequest',
		subject,
		status: 'open',
		priority: 'normal',
		deadline: '2026-01-05T17:00:00+00:00',
	})
	await transition(id, 'claim')
	await transition(id, 'complete')
	const before = await readTask(id)
	expect(before.status).toBe('completed')
	const attemptsBefore = (before.attempts ?? []).length

	await gotoAppRoute(page, `/tasks/${id}`)
	await expect(page.getByRole('main')).toContainText(/Completed|Afgerond/, {
		timeout: 20000,
	})
	await expect(finishHeading(page)).toHaveCount(0)
	items = await moreItems(page, 'Reopen')
	expect(items).not.toContain('Complete')
	expect(items).not.toContain('Claim')
	await page.getByRole('button', { name: /^(More|Meer)$/ }).click()
	await page.getByRole('menuitem', { name: /^(Reopen|Heropenen)$/ }).click()
	// A confirmation, when the page asks for one.
	const confirm = page
		.getByRole('dialog')
		.getByRole('button', { name: /^(Reopen|Heropenen|Confirm|Bevestigen)$/ })
	if (await confirm.isVisible({ timeout: 2000 }).catch(() => false)) {
		await confirm.click()
	}

	// The task is open again, with a deadline after today at the end of the
	// working day, and the reopen is on its attempt log.
	await expect
		.poll(async () => (await readTask(id)).status, { timeout: 20000 })
		.toBe('open')
	const task = await readTask(id)
	const deadline = new Date(task.deadline)
	expect(Number.isNaN(deadline.getTime()), `deadline ${task.deadline}`).toBeFalsy()
	expect(deadline.getTime()).toBeGreaterThan(Date.now())
	expect(deadline.getTime() - Date.now()).toBeLessThan(5 * 24 * 3600 * 1000)
	expect([0, 6]).not.toContain(deadline.getUTCDay())
	expect(task.attempts).toHaveLength(attemptsBefore + 1)
	expect(task.attempts[task.attempts.length - 1].result).toBe('heropend')

	// The page follows: the Finish card is back and the Attempts tab counts the reopen.
	await page.reload()
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	await expect(
		page.getByRole('tab', {
			name: new RegExp(`^(Attempts|Pogingen)\\s*${attemptsBefore + 1}$`),
		}),
	).toBeVisible()
})

test("the Mine lens lists the agent's own tasks deadline first, the overdue one on top, without a colleague's", async ({
	page,
}) => {
	const day = 24 * 3600 * 1000
	const tag = `mijnlijst${RUN}${test.info().repeatEachIndex}${test.info().retry}`
	const later = `Later ${tag}`
	const overdue = `Te laat ${tag}`
	const soon = `Morgen ${tag}`
	const team = `Groep ${tag}`
	// Made in an order that is not the deadline order.
	await makeTask({
		type: 'followUpTask',
		subject: later,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
		deadline: new Date(Date.now() + 9 * day).toISOString(),
	})
	await makeTask({
		type: 'callbackRequest',
		subject: overdue,
		status: 'open',
		priority: 'high',
		assigneeUserId: ADMIN.username,
		deadline: new Date(Date.now() - 2 * day).toISOString(),
	})
	await makeTask({
		type: 'callbackRequest',
		subject: soon,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
		deadline: new Date(Date.now() + day).toISOString(),
	})
	await makeTask({
		type: 'callbackRequest',
		subject: team,
		status: 'open',
		priority: 'normal',
		assigneeGroupId: 'admin',
		deadline: new Date(Date.now() + 2 * day).toISOString(),
	})

	await gotoAppRoute(page, '/tasks')
	const lenses = page.getByRole('group', { name: /Quick filters|Snelfilters/ })
	await lenses.getByRole('button', { name: /^(Mine|Mijn)\b/ }).click()
	const search = page.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
	await search.fill(tag)
	const rows = page.locator('tbody tr', { hasText: tag })
	await expect(rows).toHaveCount(3, { timeout: 20000 })
	await expect(rows.nth(0)).toContainText(overdue)
	await expect(rows.nth(1)).toContainText(soon)
	await expect(rows.nth(2)).toContainText(later)
	await expect(page.locator('tbody tr', { hasText: team })).toHaveCount(0)

	// The team's inbox (Team) also holds the group task.
	await lenses.getByRole('button', { name: /^(Team)\b/ }).click()
	await search.fill(tag)
	await expect(page.locator('tbody tr', { hasText: team })).toBeVisible({
		timeout: 20000,
	})
	await expect(rows).toHaveCount(4)
})

test('Plan a callback plans an information request, which the list names in words', async ({
	page,
}) => {
	const subject = `Vraag over de afvalkalender ${RUN}`
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', {
			name: /Plan a callback|Terugbelafspraak plannen|Terugbelverzoek plannen/,
		})
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 20000 })
	await dialog
		.getByLabel(/^(Subject|Onderwerp)/)
		.first()
		.fill(subject)
	await dialog.getByRole('combobox', { name: /^(Type|Soort)$/ }).click()
	await page
		.getByRole('option', { name: /^(Information request|Informatievraag)$/ })
		.first()
		.click()
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	const found = await api.get(
		`${TASKS}?subject=${encodeURIComponent(subject)}&_limit=5`,
	)
	const task = ((await found.json()).results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, 'the information request is kept').toBeTruthy()
	made.push(String(task.id ?? task['@self']?.id ?? task.uuid))
	expect(task.type).toBe('informationRequest')
	expect(task.status ?? 'open').toBe('open')

	await page
		.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
		.fill(subject)
	const row = page.locator('tbody tr', { hasText: subject })
	await expect(row).toBeVisible({ timeout: 20000 })
	await expect(row).toContainText(/Information request|Informatievraag/)
	await expect(row).not.toContainText('informationRequest')
})

test('a task list row names the task in words and an overdue open task carries the red edge', async ({
	page,
}) => {
	const day = 24 * 3600 * 1000
	const tag = `rijen${RUN}${test.info().repeatEachIndex}${test.info().retry}`
	const overdue = `Te laat ${tag}`
	const onTime = `Op tijd ${tag}`
	const finished = `Klaar na termijn ${tag}`
	await makeTask({
		type: 'callbackRequest',
		subject: overdue,
		status: 'open',
		priority: 'high',
		assigneeUserId: ADMIN.username,
		deadline: new Date(Date.now() - day).toISOString(),
	})
	await makeTask({
		type: 'followUpTask',
		subject: onTime,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
		deadline: new Date(Date.now() + 3 * day).toISOString(),
	})
	const done = await makeTask({
		type: 'informationRequest',
		subject: finished,
		status: 'open',
		priority: 'low',
		deadline: new Date(Date.now() - 2 * day).toISOString(),
	})
	await transition(done, 'claim')
	await transition(done, 'complete')

	await gotoAppRoute(page, '/tasks')
	await page.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/).fill(tag)
	const row = (subject: string) => page.locator('tbody tr', { hasText: subject })
	await expect(page.locator('tbody tr', { hasText: tag })).toHaveCount(3, {
		timeout: 20000,
	})

	// Kind, subject, handler, time limit, priority and status, in words.
	const late = row(overdue)
	await expect(late).toContainText('Callback request')
	await expect(late).toContainText(ADMIN.username)
	await expect(late).toContainText('High')
	await expect(late).toContainText('Open')
	await expect(late).toContainText(/ago|yesterday/i)
	await expect(late).not.toContainText(/callbackRequest|\bhigh\b/)
	await expect(row(onTime)).toContainText('Follow-up task')
	// A time limit days away reads as its date.
	const inThreeDays = new Date(Date.now() + 3 * day).toLocaleDateString('en-US', {
		month: 'short',
		day: 'numeric',
	})
	await expect(row(onTime)).toContainText(inThreeDays)
	await expect(row(finished)).toContainText('Information request')
	await expect(row(finished)).toContainText('Completed')

	// The overdue open task has the red leading edge; one on time and a
	// finished one past its deadline do not.
	await expect(late).toHaveClass(/cn-row--overdue/)
	await expect(late.locator('td').first()).toHaveCSS('box-shadow', /inset/)
	await expect(row(onTime)).not.toHaveClass(/cn-row--overdue/)
	await expect(row(finished)).not.toHaveClass(/cn-row--overdue/)
	await expect(row(onTime).locator('td').first()).not.toHaveCSS(
		'box-shadow',
		/inset/,
	)
})

/**
 * Tick options in a column's filter and apply them.
 *
 * @param page The page.
 * @param column The column's name (Kind, Status).
 * @param options The options to tick; an empty list clears the column's filter.
 */
async function filterColumn(
	page: Page,
	column: string,
	options: string[],
): Promise<void> {
	await page.getByRole('button', { name: `Filter by ${column}` }).click()
	if (options.length === 0) {
		await page.getByRole('button', { name: /^(Clear|Wissen)$/ }).click()
		return
	}
	for (const option of options) {
		await page
			.getByRole('checkbox', { name: option, exact: true })
			.check({ force: true })
	}
	await page.getByRole('button', { name: /^(Apply|Toepassen)$/ }).click()
}

test('the Kind and Status column filters narrow the task list, alone and together', async ({
	page,
}) => {
	const tag = `filters${RUN}${test.info().repeatEachIndex}${test.info().retry}`
	const callback = `Terugbellen ${tag}`
	const followUp = `Opvolgen ${tag}`
	const busyFollowUp = `Bezig opvolgen ${tag}`
	const question = `Informatievraag ${tag}`
	await makeTask({
		type: 'callbackRequest',
		subject: callback,
		status: 'open',
		priority: 'normal',
	})
	await makeTask({
		type: 'followUpTask',
		subject: followUp,
		status: 'open',
		priority: 'normal',
	})
	const busy = await makeTask({
		type: 'followUpTask',
		subject: busyFollowUp,
		status: 'open',
		priority: 'normal',
	})
	await transition(busy, 'claim')
	const done = await makeTask({
		type: 'informationRequest',
		subject: question,
		status: 'open',
		priority: 'low',
	})
	await transition(done, 'claim')
	await transition(done, 'complete')

	// The column filter opens below the header with its Apply button at the
	// bottom; at 720 pixels high that button falls off the screen.
	await page.setViewportSize({ width: 1440, height: 900 })
	await gotoAppRoute(page, '/tasks')
	await page.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/).fill(tag)
	const rows = page.locator('tbody tr', { hasText: tag })
	await expect(rows).toHaveCount(4, { timeout: 20000 })

	// The Kind filter offers the kinds in words; Follow-up task keeps the two follow-ups.
	await page.getByRole('button', { name: 'Filter by Kind' }).click()
	for (const kind of [
		'Callback request',
		'Follow-up task',
		'Information request',
	]) {
		await expect(
			page.getByRole('checkbox', { name: kind, exact: true }),
		).toBeAttached()
	}
	await page.keyboard.press('Escape')
	await filterColumn(page, 'Kind', ['Follow-up task'])
	await expect(rows).toHaveCount(2, { timeout: 20000 })
	await expect(
		page.locator('tbody tr', { hasText: followUp }).first(),
	).toBeVisible()
	await expect(page.locator('tbody tr', { hasText: busyFollowUp })).toBeVisible()
	for (const row of await rows.all()) {
		await expect(row).toContainText('Follow-up task')
	}

	// With Status In progress as well, only the follow-up someone is on.
	await page.getByRole('button', { name: 'Filter by Status' }).click()
	for (const status of ['Open', 'In progress', 'Completed', 'Expired']) {
		await expect(
			page.getByRole('checkbox', { name: status, exact: true }),
		).toBeAttached()
	}
	await page.keyboard.press('Escape')
	await filterColumn(page, 'Status', ['In progress'])
	await expect(rows).toHaveCount(1, { timeout: 20000 })
	await expect(rows.first()).toContainText(busyFollowUp)

	// All kinds again, Status Completed: only the answered information request.
	await filterColumn(page, 'Kind', [])
	await filterColumn(page, 'Status', [])
	await expect(rows).toHaveCount(4, { timeout: 20000 })
	await filterColumn(page, 'Status', ['Completed'])
	await expect(rows).toHaveCount(1, { timeout: 20000 })
	await expect(rows.first()).toContainText(question)
	await expect(rows.first()).toContainText('Information request')
})
