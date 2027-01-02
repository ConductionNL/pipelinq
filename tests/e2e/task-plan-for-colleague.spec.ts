/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A KCC agent plans a callback for a colleague (board PqTasks, Plan a
 * callback): kind, subject, the colleague, the client, priority and a time
 * limit are filled in; the task is kept open with the agent as its maker, the
 * colleague's bell names the task, its deadline and the client, and the
 * colleague finds it among the follow-ups on their own My work.
 *
 *   @e2e callback-management::create-callback-with-required-fields
 *   @e2e callback-management::notification-on-task-assignment
 *
 * Petra (fictitious) is made for the run in the sales group and removed
 * afterwards. crmTask is an archival schema, so OpenRegister refuses to delete
 * the task (403 SCHEMA_ARCHIVAL_IMMUTABLE): the clean-up tries, and the
 * retention job removes it later.
 *
 * @spec openspec/specs/callback-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const TASKS = '/index.php/apps/openregister/api/objects/pipelinq/crmTask'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const PETRA = {
	id: `e2e-tpc-petra-${RUN}`,
	displayName: `Petra Bakker ${RUN}`,
	password: `Tpc-${RUN}-Petra-42!`,
}
const ADMIN_STATE = path.join(__dirname, '.auth/user.json')

const CLIENT = `Bakkerij De Korenaar ${RUN}`

let api: APIRequestContext
const made: string[] = []

test.use({ storageState: { cookies: [], origins: [] } })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
			'OCS-APIREQUEST': 'true',
			Accept: 'application/json',
		},
	})
	const user = await api.post('/ocs/v2.php/cloud/users', {
		form: {
			userid: PETRA.id,
			password: PETRA.password,
			displayName: PETRA.displayName,
		},
	})
	expect(user.ok(), `creating ${PETRA.id}: ${user.status()}`).toBeTruthy()
	await api.post('/ocs/v2.php/cloud/groups', { form: { groupid: 'sales' } })
	const joined = await api.post(`/ocs/v2.php/cloud/users/${PETRA.id}/groups`, {
		form: { groupid: 'sales' },
	})
	expect(
		joined.ok(),
		`adding ${PETRA.id} to sales: ${joined.status()}`,
	).toBeTruthy()
	const client = await api.post(
		'/index.php/apps/openregister/api/objects/pipelinq/client',
		{
			data: {
				name: CLIENT,
				type: 'organization',
				contactsUid: `e2e-tpc-${RUN}`,
			},
		},
	)
	expect(client.ok(), `creating the client: ${client.status()}`).toBeTruthy()
})

test.afterAll(async () => {
	for (const id of made) {
		await api.delete(`${TASKS}/${id}`)
	}
	await api.delete(`/ocs/v2.php/cloud/users/${PETRA.id}`)
	await api.dispose()
})

/**
 * Pick an option in one of the dialog's selects.
 *
 * @param page The page.
 * @param label The select's label.
 * @param option The option's text.
 * @param search Text to type first, for a select that searches.
 */
async function pick(
	page: Page,
	label: RegExp,
	option: RegExp,
	search?: string,
): Promise<void> {
	await page.getByRole('dialog').getByRole('combobox', { name: label }).click()
	if (search) {
		await page.keyboard.type(search)
	}
	await page.getByRole('option', { name: option }).first().click()
}

test("a callback planned for a colleague is kept open with its maker and lands on the colleague's My work", async ({
	browser,
}) => {
	test.setTimeout(120000)
	const subject = `Terugbellen over status vergunning ${RUN}`
	const deadline = new Date(Date.now() + 2 * 24 * 3600 * 1000)
	const day = deadline.toISOString().slice(0, 10)

	// The agent plans the callback.
	const agent = await browser.newContext({ storageState: ADMIN_STATE })
	const page = await agent.newPage()
	await gotoAppRoute(page, '/tasks')
	await page
		.getByRole('button', { name: /Plan a callback|Terugbelverzoek plannen/ })
		.click()
	const dialog = page.getByRole('dialog')
	await expect(dialog).toBeVisible({ timeout: 20000 })
	await pick(page, /^(Type|Soort)$/, /^(Callback request|Terugbelverzoek)$/)
	await dialog
		.getByLabel(/^(Subject|Onderwerp)/)
		.first()
		.fill(subject)
	await pick(
		page,
		/^(Assignee|Behandelaar|Toegewezen aan)/,
		new RegExp(`Petra Bakker ${RUN}`),
		'Petra',
	)
	await pick(page, /^(Client|Klant)/, new RegExp(CLIENT), 'Korenaar')
	await pick(page, /^(Priority|Prioriteit)/, /^(Normal|Normaal)$/)
	await dialog
		.getByLabel(/^(Deadline)/)
		.first()
		.fill(`${day}T17:00`)
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
	await expect(dialog).toHaveCount(0, { timeout: 20000 })

	// Kept in the pipelinq register: open, for Petra, made by the agent.
	const found = await api.get(
		`${TASKS}?subject=${encodeURIComponent(subject)}&_limit=5`,
	)
	const task = ((await found.json()).results ?? []).find(
		(row: any) => row.subject === subject,
	)
	expect(task, 'the planned callback is kept').toBeTruthy()
	made.push(String(task.id ?? task['@self']?.id ?? task.uuid))
	expect(task.type).toBe('callbackRequest')
	expect(task.status).toBe('open')
	expect(task.assigneeUserId).toBe(PETRA.id)
	expect(task.priority).toBe('normal')
	expect(String(task.deadline)).toMatch(new RegExp(`^${day}`))
	expect(task.createdBy).toBe(ADMIN.username)
	expect(task.clientId, 'the client is linked').toBeTruthy()
	await agent.close()

	// Petra finds it among her follow-ups on My work.
	const colleague = await browser.newContext({
		viewport: { width: 1440, height: 1000 },
	})
	const mine = await colleague.newPage()
	await login(mine, PETRA.id, PETRA.password)
	await mine.goto('/index.php/apps/pipelinq/my-work')
	await expect(
		mine.locator('h1').filter({ hasText: 'My work' }).first(),
	).toBeVisible({ timeout: 30000 })
	for (let round = 0; round < 3; round++) {
		const overlay = mine
			.locator(
				'.cn-support-dialog, [data-testid="cn-support-dialog"], .cn-walkthrough',
			)
			.first()
		if (
			!(await overlay
				.waitFor({ timeout: 5000 })
				.then(() => true)
				.catch(() => false))
		) {
			break
		}
		await dismissSupportDialog(mine)
		await dismissWalkthrough(mine)
	}

	// The bell names the task, its deadline and the client.
	await mine.getByRole('button', { name: /^(Notifications|Meldingen)$/ }).click()
	const notice = mine.locator('.notification', {
		hasText: `Task assigned: ${subject}`,
	})
	await expect(notice).toBeVisible({ timeout: 20000 })
	const shortDay = new Date(`${day}T12:00:00Z`).toLocaleDateString('en-US', {
		month: 'numeric',
		day: 'numeric',
		year: '2-digit',
		timeZone: 'UTC',
	})
	await expect(notice).toContainText(`Deadline: ${shortDay}`)
	await expect(notice).toContainText(`Client: ${CLIENT}`)
	await mine.keyboard.press('Escape')

	await mine
		.getByRole('radiogroup', { name: 'Show' })
		.getByText('Follow-ups', { exact: true })
		.click()
	const list = mine.locator('[data-cn-widget-id="my-follow-ups"]')
	await expect(
		list.getByTestId('cn-record-list-item').filter({ hasText: subject }),
	).toBeVisible({ timeout: 20000 })
	await colleague.close()
})
