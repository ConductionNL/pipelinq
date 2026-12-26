/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work's follow-up rows (REQ-MW-120) and its Recent activity section
 * (REQ-MW-110), driven in the browser as handlers whose work this file seeds.
 *
 * Noor (fictitious) gets three follow-ups: one planned today at 22:00 UTC,
 * one in three days and one missed two days ago, plus a lead that the admin
 * changes once so Recent activity has an entry. Eva gets nothing, so her
 * Recent activity is empty. Both are in the sales group, the group whose
 * members read and work pipelinq items. Everything is removed in afterAll.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-upcoming-follow-ups-read-at-a-glance-req-mw-120
 * @spec openspec/specs/my-work/spec.md#requirement-recent-activity-on-my-items-req-mw-110
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'
import { dismissSupportDialog, dismissWalkthrough } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const DAY = 86_400_000
const GROUP = 'sales'

interface Handler {
	id: string
	displayName: string
	password: string
}

const NOOR: Handler = {
	id: `e2e-mwf-noor-${RUN}`,
	displayName: `Noor Bellen ${RUN}`,
	password: `Mwf-${RUN}-Noor-42!`,
}
const EVA: Handler = {
	id: `e2e-mwf-eva-${RUN}`,
	displayName: `Eva Stil ${RUN}`,
	password: `Mwf-${RUN}-Eva-42!`,
}

const TITLE = {
	today: `Terugbellen over de parkeervergunning ${RUN}`,
	inThree: `Offerte nabellen ${RUN}`,
	missed: `Klant terugbellen over de aanslag ${RUN}`,
	lead: `Schoonmaakcontract stadskantoor ${RUN}`,
	ticket: `Vraag over de afvalpas ${RUN}`,
}

const ids: Array<{ schema: string; id: string }> = []
let leadId = ''
let admin: APIRequestContext

test.use({ storageState: { cookies: [], origins: [] } })
test.describe.configure({ mode: 'serial', timeout: 90_000 })

/**
 * A UTC date-time relative to today.
 *
 * @param days Days from today (negative is in the past).
 * @param time `HH:MM` in UTC.
 */
function at(days: number, time: string): string {
	return `${new Date(Date.now() + days * DAY).toISOString().slice(0, 10)}T${time}:00+00:00`
}

/**
 * Create an object as the admin and remember it for afterAll.
 *
 * @param schema The pipelinq schema.
 * @param body The object.
 */
async function make(schema: string, body: Record<string, unknown>): Promise<string> {
	const res = await admin.post(`${OBJECTS}/${schema}`, { data: body })
	expect(
		res.ok(),
		`creating a ${schema}: ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const id = (await res.json()).id as string
	ids.push({ schema, id })
	return id
}

/**
 * Make an account in the sales group.
 *
 * @param handler The handler.
 */
async function provision(handler: Handler): Promise<void> {
	const made = await admin.post('/ocs/v2.php/cloud/users', {
		form: {
			userid: handler.id,
			password: handler.password,
			displayName: handler.displayName,
		},
	})
	expect(made.ok(), `creating ${handler.id}: ${made.status()}`).toBeTruthy()
	await admin.post('/ocs/v2.php/cloud/groups', { form: { groupid: GROUP } })
	const joined = await admin.post(`/ocs/v2.php/cloud/users/${handler.id}/groups`, {
		form: { groupid: GROUP },
	})
	expect(
		joined.ok(),
		`adding ${handler.id} to ${GROUP}: ${joined.status()}`,
	).toBeTruthy()
}

/**
 * Open My work as a handler, past the one-time support dialog and tour.
 *
 * @param page The page.
 * @param handler Who signs in.
 * @param width The viewport width.
 */
async function openMyWork(
	page: Page,
	handler: Handler,
	width = 1440,
): Promise<void> {
	await page.setViewportSize({ width, height: 1000 })
	await login(page, handler.id, handler.password)
	await page.goto('/index.php/apps/pipelinq/my-work')
	await expect(
		page.locator('h1').filter({ hasText: 'My work' }).first(),
	).toBeVisible({ timeout: 30_000 })
	// A new account gets the support dialog and then the tour, one after the
	// other; each covers the page until it is closed.
	for (let round = 0; round < 3; round++) {
		const overlay = page
			.locator(
				'.cn-support-dialog, [data-testid="cn-support-dialog"], .cn-walkthrough',
			)
			.first()
		const shown = await overlay
			.waitFor({ timeout: 5_000 })
			.then(() => true)
			.catch(() => false)
		if (!shown) {
			break
		}
		await dismissSupportDialog(page)
		await dismissWalkthrough(page)
	}
}

/**
 * One of My work's widgets by its manifest id.
 *
 * @param page The page.
 * @param widgetId The widget id.
 */
function widget(page: Page, widgetId: string): Locator {
	return page.locator(`[data-cn-widget-id="${widgetId}"]`)
}

/**
 * The row of a record list that carries a title.
 *
 * @param scope The list.
 * @param title The title.
 */
function row(scope: Locator, title: string): Locator {
	return scope.getByTestId('cn-record-list-item').filter({ hasText: title })
}

/**
 * Narrow My work to the follow-ups.
 *
 * @param page The page.
 */
async function followUpsOnly(page: Page): Promise<Locator> {
	await page
		.getByRole('radiogroup', { name: 'Show' })
		.getByText('Follow-ups', { exact: true })
		.click()
	await expect(page).toHaveURL(/lens=tasks/)
	const list = widget(page, 'my-follow-ups')
	await expect(list.getByRole('heading', { name: 'My follow-ups' })).toBeVisible()
	return list
}

test.beforeAll(async () => {
	admin = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
		},
	})
	await provision(NOOR)
	await provision(EVA)

	await make('crmTask', {
		subject: TITLE.today,
		type: 'callbackRequest',
		assigneeUserId: NOOR.id,
		deadline: at(0, '22:00'),
	})
	await make('crmTask', {
		subject: TITLE.inThree,
		type: 'followUpTask',
		assigneeUserId: NOOR.id,
		deadline: at(3, '12:00'),
	})
	await make('crmTask', {
		subject: TITLE.missed,
		type: 'callbackRequest',
		assigneeUserId: NOOR.id,
		deadline: at(-2, '12:00'),
	})

	const pipeline = await make('pipeline', {
		title: `Verkoop e2e ${RUN}`,
		stages: [
			{ name: 'Nieuw', order: 1 },
			{ name: 'Voorstel', order: 2 },
		],
	})
	leadId = await make('lead', {
		title: TITLE.lead,
		assignee: NOOR.id,
		pipeline,
		stage: 'Nieuw',
		status: 'open',
		expectedCloseDate: at(20, '12:00').slice(0, 10),
	})
	// A colleague moves the lead on: the change Recent activity reports.
	const moved = await admin.patch(`${OBJECTS}/lead/${leadId}`, {
		data: { stage: 'Voorstel' },
	})
	expect(moved.ok(), `moving the lead: ${moved.status()}`).toBeTruthy()

	// A colleague takes a ticket of Noor's into progress: a status change.
	const ticketId = await make('ticket', {
		ticketType: 'request',
		title: TITLE.ticket,
		status: 'new',
		priority: 'normal',
		assignee: NOOR.id,
	})
	const started = await admin.patch(`${OBJECTS}/ticket/${ticketId}`, {
		data: { status: 'in_progress' },
	})
	expect(started.ok(), `starting the ticket: ${started.status()}`).toBeTruthy()
})

test.afterAll(async () => {
	if (admin === undefined) {
		return
	}
	for (const { schema, id } of ids.reverse()) {
		await admin.delete(`${OBJECTS}/${schema}/${id}`).catch(() => undefined)
	}
	for (const handler of [NOOR, EVA]) {
		await admin
			.delete(`/ocs/v2.php/cloud/users/${handler.id}`)
			.catch(() => undefined)
	}
	await admin.dispose()
})

/**
 * @e2e my-work::a-call-back-planned-this-afternoon
 */
test('a follow-up planned later today reads its time and "Follow-up today"', async ({
	page,
}) => {
	test.skip(
		new Date().getUTCHours() >= 22,
		'the follow-up is planned at 22:00 UTC today; after that it is overdue',
	)
	await openMyWork(page, NOOR)
	const today = row(await followUpsOnly(page), TITLE.today)
	await expect(today).toHaveCount(1)
	await expect(today).toContainText('planned 22:00')
	await expect(today.getByTestId('cn-record-list-due')).toHaveText(
		'Follow-up today',
	)
})

/**
 * @e2e my-work::a-follow-up-later-this-week
 */
test('a follow-up in three days reads "In 3 days"', async ({ page }) => {
	await openMyWork(page, NOOR)
	const later = row(await followUpsOnly(page), TITLE.inThree)
	await expect(later).toHaveCount(1)
	await expect(later.getByTestId('cn-record-list-due')).toHaveText('In 3 days')
})

/**
 * @e2e my-work::a-missed-follow-up
 */
test('a missed follow-up reads "2 days overdue" and stands under Overdue on a phone', async ({
	page,
}) => {
	await openMyWork(page, NOOR)
	const missed = row(await followUpsOnly(page), TITLE.missed)
	await expect(missed.getByTestId('cn-record-list-due')).toHaveText(
		'2 days overdue',
	)
	await expect(missed.getByTestId('cn-record-list-due')).toHaveClass(
		/cn-record-list__due--danger/,
	)

	await page.setViewportSize({ width: 375, height: 800 })
	const phone = widget(page, 'my-items-phone')
	await expect(phone).toContainText(TITLE.missed)
	const text = (await phone.innerText()).replace(/\s+/g, ' ')
	const overdue = text.search(/overdue/i)
	expect(overdue, 'an Overdue heading').toBeGreaterThanOrEqual(0)
	expect(
		text.indexOf(TITLE.missed),
		'the missed follow-up under Overdue',
	).toBeGreaterThan(overdue)
	expect(
		text.indexOf(TITLE.missed),
		'the missed follow-up before the follow-up in three days',
	).toBeLessThan(text.indexOf(TITLE.inThree))
})

/**
 * @e2e my-work::an-entry-opens-its-item
 */
test('a Recent activity entry for a lead opens the lead', async ({ page }) => {
	await openMyWork(page, NOOR)
	const activity = widget(page, 'my-activity')
	await expect(
		activity.getByRole('heading', { name: 'Recent activity' }),
	).toBeVisible()
	const entry = activity.getByRole('link').filter({ hasText: TITLE.lead }).first()
	await expect(entry).toBeVisible({ timeout: 15_000 })
	await expect(entry).toContainText('Lead')
	await entry.click()
	await expect(page).toHaveURL(new RegExp(`/leads/${leadId}`))
	await expect(
		page.getByText(TITLE.lead).locator('visible=true').first(),
	).toBeVisible({ timeout: 30_000 })
})

/**
 * @e2e my-work::changes-on-my-items-since-yesterday
 *
 * The scenario's change is two hours old; the run's change is seconds old, so
 * the relative time reads "just now" rather than "2 h ago". What is asserted
 * is the shape: the ticket, a relative time, who changed it and that the
 * status changed.
 */
test("a colleague's status change on a ticket of the handler is listed under Recent activity", async ({
	page,
}) => {
	await openMyWork(page, NOOR)
	const activity = widget(page, 'my-activity')
	await expect(
		activity.getByRole('heading', { name: 'Recent activity' }),
	).toBeVisible()
	const entry = activity
		.getByTestId('cn-record-list-item')
		.filter({ hasText: TITLE.ticket })
		.first()
	await expect(entry).toBeVisible({ timeout: 15_000 })
	await expect(entry.locator('.cn-status-badge')).toHaveText('Request')
	await expect(entry.locator('.cn-record-list__meta')).toHaveText(
		/^(just now|\d+ (min|h) ago) · admin · status\b/,
	)
})

/**
 * @e2e my-work::nothing-changed
 */
test('Recent activity of a handler whose items did not change says so', async ({
	page,
}) => {
	await openMyWork(page, EVA)
	const activity = widget(page, 'my-activity')
	await expect(
		activity.getByRole('heading', { name: 'Recent activity' }),
	).toBeVisible()
	await expect(activity).toContainText('No recent activity on your items')
	await expect(activity.getByRole('link')).toHaveCount(0)
})

/**
 * @e2e my-work::collapsed-stays-collapsed
 */
test('Recent activity stays collapsed after a reload', async ({ page }) => {
	await openMyWork(page, NOOR)
	const activity = widget(page, 'my-activity')
	const entry = activity.getByRole('link').filter({ hasText: TITLE.lead }).first()
	await expect(entry).toBeVisible({ timeout: 15_000 })

	await activity
		.getByRole('button', { name: /collapse|fold|hide/i })
		.first()
		.click()
	await expect(entry).toBeHidden()

	await page.reload()
	await expect(
		page.locator('h1').filter({ hasText: 'My work' }).first(),
	).toBeVisible({ timeout: 30_000 })
	await expect(
		widget(page, 'my-activity').getByRole('heading', {
			name: 'Recent activity',
		}),
	).toBeVisible()
	await expect(
		widget(page, 'my-activity')
			.getByRole('link')
			.filter({ hasText: TITLE.lead }),
	).toHaveCount(0)
})
