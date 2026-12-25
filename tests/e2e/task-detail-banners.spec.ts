/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a backoffice agent sees on a task page before calling back (board
 * PqTask): the callback number and the customer's preferred time stand out in
 * highlighted banners above the task, the page names the task's kind, subject,
 * status, priority, time limit, handler and who made it, and attempts without
 * an answer keep the task in progress, are counted on the Attempts tab, and
 * after the third one the page suggests finishing the task.
 *
 *   @e2e callback-management::create-callback-with-preferred-time-slot
 *   @e2e callback-management::view-task-detail
 *   @e2e callback-management::log-unsuccessful-callback-attempt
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
 * The page's highlighted banners.
 *
 * @param page The page.
 */
function banners(page: Page) {
	return page.getByTestId('cn-banner-widget-text')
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

test('a preferred time entered in Plan a callback is kept and stands out in a banner on the task page', async ({
	page,
}) => {
	const subject = `Terugbellen over vergunning ${RUN}`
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
	await dialog
		.getByLabel(/^(Preferred time|Voorkeurstijd)/i)
		.first()
		.fill('Dinsdag 14:00 - 16:00')
	await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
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
	expect(task.preferredTimeSlot).toBe('Dinsdag 14:00 - 16:00')

	await gotoAppRoute(page, `/tasks/${id}`)
	await expect(
		banners(page).filter({
			hasText: 'Preferred time to call: Dinsdag 14:00 - 16:00',
		}),
	).toBeVisible({ timeout: 20000 })
	// No callback number was given, so no number banner.
	await expect(banners(page).filter({ hasText: /Call back on/ })).toHaveCount(0)
})

test('the task page shows the task in full, with the callback number and preferred time in banners', async ({
	page,
}) => {
	const subject = `Status vergunning dakkapel ${RUN}`
	const deadline = new Date(Date.now() + 2 * 24 * 3600 * 1000)
	deadline.setUTCHours(15, 0, 0, 0)
	const id = await makeTask({
		type: 'callbackRequest',
		subject,
		description: 'Burger wil weten wanneer het besluit komt.',
		status: 'open',
		priority: 'high',
		assigneeUserId: ADMIN.username,
		createdBy: ADMIN.username,
		deadline: deadline.toISOString(),
		callbackPhoneNumber: '+31 6 98765432',
		preferredTimeSlot: 'Woensdagochtend',
	})

	await gotoAppRoute(page, `/tasks/${id}`)
	const main = page.getByRole('main')
	// The subject is the page title, with the kind and status beside it.
	await expect(page.getByRole('heading', { name: subject })).toBeVisible({
		timeout: 20000,
	})
	await expect(main).toContainText('Callback request')
	await expect(main).toContainText('Open')
	// Both banners, number first.
	await expect(
		banners(page).filter({ hasText: 'Call back on +31 6 98765432' }),
	).toBeVisible()
	await expect(
		banners(page).filter({ hasText: 'Preferred time to call: Woensdagochtend' }),
	).toBeVisible()
	// The task's fields: priority, time limit, handler, description.
	await expect(main).toContainText('High')
	await expect(main).toContainText(/Time limit/)
	await expect(main).toContainText(ADMIN.username)
	await expect(main).toContainText('Burger wil weten wanneer het besluit komt.')
	// Who made it, and when: the latest history names the creation.
	await expect(page.getByText(/Created by/).first()).toBeVisible()

	// A task without a number or preferred time has neither banner.
	const plain = await makeTask({
		type: 'followUpTask',
		subject: `Zonder nummer ${RUN}`,
		status: 'open',
		priority: 'normal',
	})
	await gotoAppRoute(page, `/tasks/${plain}`)
	await expect(
		page.getByRole('heading', { name: `Zonder nummer ${RUN}` }),
	).toBeVisible({ timeout: 20000 })
	await expect(
		banners(page).filter({ hasText: /Call back on|Preferred time to call/ }),
	).toHaveCount(0)
})

test('attempts without an answer keep the task in progress, are counted, and the third suggests finishing', async ({
	page,
}) => {
	test.setTimeout(90000)
	const id = await makeTask({
		type: 'callbackRequest',
		subject: `Niet bereikbaar ${RUN}`,
		status: 'open',
		priority: 'normal',
		callbackPhoneNumber: '+31 6 12345678',
	})
	const claimed = await api.post(
		`/index.php/apps/openregister/api/objects/${id}/transition`,
		{ data: { action: 'claim' } },
	)
	expect(claimed.ok(), `claiming: ${claimed.status()}`).toBeTruthy()
	expect((await readTask(id)).status).toBe('in_progress')
	const hint = () =>
		banners(page).filter({ hasText: /Three attempts without an answer/ })

	await gotoAppRoute(page, `/tasks/${id}`)
	for (let attempt = 1; attempt <= 3; attempt++) {
		const card = finishCard(page)
		await expect(card).toBeVisible({ timeout: 20000 })
		// No suggestion before the third attempt.
		await expect(hint()).toHaveCount(0)
		await card.getByRole('textbox').fill('niet_bereikbaar')
		await card
			.getByRole('button', { name: /^(Log attempt|Poging vastleggen)$/ })
			.click()
		await expect(card).toContainText(/Attempt logged\.|Poging vastgelegd\./, {
			timeout: 20000,
		})
		await expect
			.poll(async () => ((await readTask(id)).attempts ?? []).length, {
				timeout: 20000,
			})
			.toBe(attempt)
		await page.reload()
		await expect(
			page.getByRole('tab', {
				name: new RegExp(`^(Attempts|Pogingen)\\s*${attempt}$`),
			}),
		).toBeVisible({ timeout: 20000 })
	}

	// Each attempt is on the log with its time and result; the task stays in progress.
	const task = await readTask(id)
	expect(task.status).toBe('in_progress')
	expect(task.attempts).toHaveLength(3)
	for (const entry of task.attempts) {
		expect(JSON.stringify(entry)).toContain('niet_bereikbaar')
		expect(entry.timestamp).toBeTruthy()
	}
	// After the third: the suggestion to finish.
	await expect(hint()).toBeVisible({ timeout: 20000 })

	// Once finished, the suggestion is gone with the Finish card.
	const card = finishCard(page)
	await card.getByRole('textbox').fill('Drie keer geen gehoor, brief gestuurd')
	await card.getByRole('button', { name: /^(Finish|Afronden)$/ }).click()
	await expect
		.poll(async () => (await readTask(id)).status, { timeout: 20000 })
		.toBe('completed')
	await page.reload()
	await expect(page.getByRole('main')).toContainText(/Completed|Afgerond/, {
		timeout: 20000,
	})
	await expect(hint()).toHaveCount(0)
	// The result it was finished with reads on the task.
	await expect(page.getByRole('main')).toContainText(
		'Drie keer geen gehoor, brief gestuurd',
	)
})
