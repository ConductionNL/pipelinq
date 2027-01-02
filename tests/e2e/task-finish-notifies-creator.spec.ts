/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A colleague finishes a callback on its page (board PqTask "Deze taak
 * afronden"): the task is completed with the result and the time it was
 * finished, and the agent who planned it (createdBy) finds a notification in
 * their bell that names the task and the result.
 *
 *   @e2e callback-management::complete-a-callback-task
 *   @e2e callback-management::notification-on-task-completion
 *
 * The task is planned by the administrator through the OpenRegister API, so
 * createdBy is the administrator; the colleague is made through the
 * provisioning API when missing and put in the sales group, which may work
 * pipelinq's register. crmTask is archival, so the clean-up's delete is
 * refused and the retention job removes the task later.
 *
 * @spec openspec/specs/callback-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import { dismissWalkthrough, gotoAppRoute } from './helpers/pipelinq.ts'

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

let api: APIRequestContext
const made: string[] = []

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

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
			'OCS-APIREQUEST': 'true',
			Accept: 'application/json',
		},
	})
	// The colleague, once; a second run finds them (OCS 102).
	await api.post('/ocs/v2.php/cloud/users', {
		form: { userid: MARK.uid, password: MARK.password, displayName: MARK.name },
	})
	await api.post('/ocs/v2.php/cloud/groups', { form: { groupid: 'sales' } })
	await api.post(`/ocs/v2.php/cloud/users/${MARK.uid}/groups`, {
		form: { groupid: 'sales' },
	})
	expect(
		(await api.get(`/ocs/v2.php/cloud/users/${MARK.uid}`)).ok(),
		`the colleague ${MARK.uid} exists`,
	).toBeTruthy()
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${TASKS}/${id}`)
	}
	await api.dispose()
})

test('a colleague finishes a callback with the result, and the agent who planned it is notified with that result', async ({
	page,
	browser,
}) => {
	test.setTimeout(120000)
	const subject = `Terugbellen over doorlooptijd ${RUN}`
	const result = `Burger geinformeerd over doorlooptijd ${RUN}`
	const created = await api.post(TASKS, {
		data: {
			type: 'callbackRequest',
			subject,
			status: 'open',
			priority: 'normal',
			assigneeUserId: MARK.uid,
			callbackPhoneNumber: '0612345678',
		},
	})
	expect(created.ok(), `creating the task: ${created.status()}`).toBeTruthy()
	const body = await created.json()
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push(id)
	expect((await readTask(id)).createdBy ?? body['@self']?.owner).toBe(
		ADMIN.username,
	)

	// Mark finishes it on the task page.
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const markPage = await context.newPage()
	await login(markPage, MARK.uid, MARK.password)
	await gotoAppRoute(markPage, `/tasks/${id}`)
	// A first visit greets Mark with the walkthrough.
	await dismissWalkthrough(markPage)
	const card = markPage.getByRole('region', {
		name: /^(Finish this task|Deze taak afronden)$/,
	})
	await expect(card).toBeVisible({ timeout: 20000 })
	await card.getByRole('textbox').fill(result)
	const started = Date.now()
	await card.getByRole('button', { name: /^(Finish|Afronden)$/ }).click()
	await expect(markPage.getByRole('main')).toContainText(/Completed|Afgerond/, {
		timeout: 20000,
	})
	await context.close()

	// Completed, with the result and the moment it was finished.
	const task = await readTask(id)
	expect(task.status).toBe('completed')
	expect(task.resultText).toBe(result)
	const completedAt = new Date(task.completedAt).getTime()
	expect(Number.isNaN(completedAt), `completedAt ${task.completedAt}`).toBeFalsy()
	expect(Math.abs(completedAt - started)).toBeLessThan(5 * 60 * 1000)

	// The agent who planned it finds it in the bell, with the result.
	await page.goto('/index.php/apps/dashboard/')
	await page.getByRole('button', { name: /^(Notifications|Meldingen)$/ }).click()
	const notice = page.locator('.notification', { hasText: subject })
	await expect(notice).toBeVisible({ timeout: 20000 })
	await expect(notice).toContainText(/Task completed|Taak afgerond/)
	await expect(notice).toContainText(result)
})
