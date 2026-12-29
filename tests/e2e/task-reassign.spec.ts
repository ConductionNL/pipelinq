/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reassigning a task from its page (board PqTask): "Reassign to a colleague"
 * makes the chosen colleague the handler, clears the group, writes a
 * "hertoegewezen" entry on the attempt log and puts a notification in the
 * colleague's bell naming the task and its deadline; "Back to a group" hands a claimed task
 * back to a group, clears the handler, and the task is in that group's inbox
 * again. The page offers the steps that fit the status: Claim on an open group
 * task, Finish, Log attempt and the two reassign steps on a task in progress,
 * Reopen (and no reassigning) on a finished one.
 *
 *   @e2e callback-management::reassign-to-different-colleague
 *   @e2e callback-management::notification-on-task-reassignment
 *   @e2e callback-management::reassign-back-to-group
 *   @e2e callback-management::task-action-buttons-based-on-status
 *
 * Tasks are made through the OpenRegister API with a subject unique to the
 * run. crmTask is an archival schema, so OpenRegister refuses to delete them
 * (403 SCHEMA_ARCHIVAL_IMMUTABLE): the clean-up tries, and the retention job
 * removes them later. The colleague and the group are made through the
 * provisioning API when missing.
 *
 * @spec openspec/specs/callback-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import {
	clickHeaderAction,
	gotoAppRoute,
	openActionsOverflow,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const TASKS = '/index.php/apps/openregister/api/objects/pipelinq/crmTask'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const MARK = {
	uid: 'mark.degroot',
	name: 'Mark de Groot',
	password: 'Reassign-Mark-2026!',
}
const GROUP = { gid: 'vergunningen', name: 'Afdeling Vergunningen' }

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
 * @param action claim, complete or reopen.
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
 * The names the page's More menu offers once it offers a given step. The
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
				await openActionsOverflow(page)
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
 * Pick an entry in a Nextcloud user or group picker of a dialog.
 *
 * @param page The page.
 * @param label The picker's label.
 * @param search What to type.
 * @param option The option to choose.
 */
async function pick(
	page: Page,
	label: RegExp,
	search: string,
	option: RegExp,
): Promise<void> {
	const dialog = page.getByRole('dialog')
	const box = dialog
		.getByRole('combobox', { name: label })
		.or(dialog.getByLabel(label))
		.first()
	await box.click()
	await page.keyboard.type(search)
	await page.getByRole('option', { name: option }).first().click()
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
	// The colleague and the group, once. A second run finds them (OCS 102).
	await api.post('/ocs/v2.php/cloud/users', {
		form: { userid: MARK.uid, password: MARK.password, displayName: MARK.name },
	})
	await api.post('/ocs/v2.php/cloud/groups', {
		form: { groupid: GROUP.gid, displayname: GROUP.name },
	})
	// Pipelinq's register is open to the sales group; the colleague is in it.
	await api.post('/ocs/v2.php/cloud/groups', { form: { groupid: 'sales' } })
	await api.post(`/ocs/v2.php/cloud/users/${MARK.uid}/groups`, {
		form: { groupid: 'sales' },
	})
	const mark = await api.get(`/ocs/v2.php/cloud/users/${MARK.uid}`)
	expect(mark.ok(), `the colleague ${MARK.uid} exists`).toBeTruthy()
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${TASKS}/${id}`)
	}
	await api.dispose()
})

test('Reassign to a colleague makes them the handler, logs hertoegewezen, and the colleague is notified', async ({
	page,
	browser,
}) => {
	test.setTimeout(120000)
	const subject = `Doorzetten naar Mark ${RUN}`
	const deadline = new Date(Date.now() + 2 * 24 * 3600 * 1000).toISOString()
	const id = await makeTask({
		type: 'callbackRequest',
		subject,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
		deadline,
	})
	await transition(id, 'claim')

	await gotoAppRoute(page, `/tasks/${id}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	await clickHeaderAction(
		page,
		/^(Reassign to a colleague|Toewijzen aan een collega)$/,
	)
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 10000 })
	await pick(page, /^(Colleague|Collega)/, 'Mark', new RegExp(MARK.name))
	await dialog
		.getByRole('button', {
			name: /^(Save|Opslaan|Create|Aanmaken|Submit|Versturen)$/,
		})
		.click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	// Mark handles it now, no group, and the reassignment is on the attempt log.
	await expect
		.poll(async () => (await readTask(id)).assigneeUserId, { timeout: 20000 })
		.toBe(MARK.uid)
	const task = await readTask(id)
	expect(task.assigneeGroupId ?? null).toBeNull()
	expect(task.attempts[task.attempts.length - 1].result).toBe('hertoegewezen')

	// The page follows: Mark is the assignee and the Attempts tab lists the entry.
	await page.reload()
	await expect(page.getByRole('main')).toContainText(MARK.name, { timeout: 20000 })
	await page.getByRole('tab', { name: /^(Attempts|Pogingen)/ }).click()
	await expect(page.getByRole('main')).toContainText('hertoegewezen')

	// Mark's bell names the task.
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const markPage = await context.newPage()
	await login(markPage, MARK.uid, MARK.password)
	await markPage.goto('/index.php/apps/dashboard/')
	await markPage
		.getByRole('button', { name: /^(Notifications|Meldingen)$/ })
		.click()
	const notice = markPage.locator('.notification', {
		hasText: `Task reassigned to you: ${subject}`,
	})
	await expect(notice).toBeVisible({ timeout: 20000 })
	// The deadline is in the message, as its date and time (not the epoch).
	const day = new Date(deadline).toLocaleDateString('en-US', {
		month: 'numeric',
		day: 'numeric',
		year: '2-digit',
		timeZone: 'UTC',
	})
	await expect(notice).toContainText(`Deadline: ${day}`)
	await context.close()
})

test('Back to a group hands a claimed task to the group, clears the handler, and it is in the group inbox again', async ({
	page,
}) => {
	test.setTimeout(90000)
	const subject = `Terug naar de groep ${RUN}`
	const id = await makeTask({
		type: 'callbackRequest',
		subject,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
	})
	await transition(id, 'claim')

	await gotoAppRoute(page, `/tasks/${id}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	await clickHeaderAction(page, /^(Back to a group|Terug naar een groep)$/)
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 10000 })
	await pick(page, /^(Group|Groep)/, 'Vergun', new RegExp(GROUP.name))
	await dialog
		.getByRole('button', {
			name: /^(Save|Opslaan|Create|Aanmaken|Submit|Versturen)$/,
		})
		.click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	await expect
		.poll(async () => (await readTask(id)).assigneeGroupId, { timeout: 20000 })
		.toBe(GROUP.gid)
	const task = await readTask(id)
	expect(task.assigneeUserId ?? null).toBeNull()
	expect(task.attempts[task.attempts.length - 1].result).toBe('hertoegewezen')

	// The task list's unassigned (group) inbox holds it again.
	await gotoAppRoute(page, '/tasks')
	const lenses = page.getByRole('group', { name: /Quick filters|Snelfilters/ })
	await lenses.getByRole('button', { name: /^(Team)\b/ }).click()
	await page
		.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
		.fill(subject)
	await expect(page.locator('tbody tr', { hasText: subject })).toBeVisible({
		timeout: 20000,
	})
	await lenses.getByRole('button', { name: /^(Mine|Mijn)\b/ }).click()
	await page
		.getByPlaceholder(/^(Search this list|Zoek in deze lijst)$/)
		.fill(subject)
	await expect(page.locator('tbody tr', { hasText: subject })).toHaveCount(0, {
		timeout: 20000,
	})
})

test('the page offers the steps that fit the status: Claim, then Finish, Log attempt and Reassign, then Reopen', async ({
	page,
}) => {
	test.setTimeout(90000)
	const reassignUser = /^(Reassign to a colleague|Toewijzen aan een collega)$/
	const reassignGroup = /^(Back to a group|Terug naar een groep)$/

	// Open and with a group: Claim.
	const waiting = await makeTask({
		type: 'callbackRequest',
		subject: `Knoppen open ${RUN}`,
		status: 'open',
		priority: 'normal',
		assigneeGroupId: GROUP.gid,
	})
	await gotoAppRoute(page, `/tasks/${waiting}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	let items = await moreItems(page, 'Claim')
	expect(items).not.toContain('Reopen')

	// In progress: Finish, Log attempt (the "not reachable" step) and both reassign steps; no Claim.
	const busy = await makeTask({
		type: 'callbackRequest',
		subject: `Knoppen bezig ${RUN}`,
		status: 'open',
		priority: 'normal',
		assigneeUserId: ADMIN.username,
	})
	await transition(busy, 'claim')
	await gotoAppRoute(page, `/tasks/${busy}`)
	await expect(finishHeading(page)).toBeVisible({ timeout: 20000 })
	await expect(
		page.getByRole('button', { name: /^(Finish|Afronden)$/ }).first(),
	).toBeVisible()
	await expect(
		page.getByRole('button', { name: /^(Log attempt|Poging vastleggen)$/ }),
	).toBeVisible()
	items = await moreItems(page, 'Complete')
	expect(items).not.toContain('Claim')
	expect(items.some((name) => reassignUser.test(name))).toBeTruthy()
	expect(items.some((name) => reassignGroup.test(name))).toBeTruthy()

	// Finished: Reopen, and nothing to finish or reassign.
	const done = await makeTask({
		type: 'callbackRequest',
		subject: `Knoppen klaar ${RUN}`,
		status: 'open',
		priority: 'normal',
	})
	await transition(done, 'claim')
	await transition(done, 'complete')
	await gotoAppRoute(page, `/tasks/${done}`)
	await expect(page.getByRole('main')).toContainText(/Completed|Afgerond/, {
		timeout: 20000,
	})
	await expect(finishHeading(page)).toHaveCount(0)
	items = await moreItems(page, 'Reopen')
	expect(items).not.toContain('Claim')
	expect(
		items.some((name) => reassignUser.test(name) || reassignGroup.test(name)),
	).toBeFalsy()
})
