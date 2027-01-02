/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work with work of its own: the groups, terms, counts, the completed
 * switch, the type filter, the phone list and the week tiles, driven in the
 * browser as a handler whose whole workload this file seeds.
 *
 * The earlier spec-coverage/my-work.spec.ts excluded these scenarios because
 * they "require assigned items". They do, so this file makes them: two
 * handlers are created for the run (Mira, who gets one item of every shape,
 * and Ruud, who gets a single ticket without a term), with their tickets,
 * a lead in a pipeline of the run's own and a follow-up. Nothing reads demo
 * data and nothing the file did not make is changed; everything is removed
 * again in afterAll. Mira and Ruud are fictitious.
 *
 * Mira's work (terms relative to the run's day):
 *   late      request, high, term two days ago        -> Answer today, "2 days overdue"
 *   today     complaint, normal, term today 20:00 UTC  -> Answer today, not overdue
 *   replied   request, awaited and resumed, term +4d   -> Waiting on me
 *   noTerm    request, no term                         -> Waiting on me, "No due date"
 *   waiting   request, awaiting the customer, +3d      -> Waiting on the customer
 *   done      request, completed                       -> only with Show completed
 *   lead      lead, urgent, closing yesterday          -> Answer today, Lead pill
 *   followUp  call-back request, deadline +3d 09:00    -> Waiting on me, Follow-up pill
 *
 * @spec openspec/specs/my-work/spec.md#requirement-grouping-by-what-to-do-mvp
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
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
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const DAY = 86_400_000
const GROUP = 'sales'

interface Handler {
	id: string
	displayName: string
	password: string
}

const MIRA: Handler = {
	id: `e2e-mw-mira-${RUN}`,
	displayName: `Mira Werkman ${RUN}`,
	password: `Mw-${RUN}-Mira-42!`,
}
const RUUD: Handler = {
	id: `e2e-mw-ruud-${RUN}`,
	displayName: `Ruud Leeg ${RUN}`,
	password: `Mw-${RUN}-Ruud-42!`,
}

const TITLE = {
	late: `Parkeervergunning verlopen ${RUN}`,
	today: `Klacht over de afvalinzameling ${RUN}`,
	replied: `Vraag over de kapvergunning ${RUN}`,
	noTerm: `Adreswijziging doorgeven ${RUN}`,
	waiting: `Ontbrekende bijlage bouwaanvraag ${RUN}`,
	done: `Uittreksel aangevraagd ${RUN}`,
	lead: `Onderhoudscontract gemeentehuis ${RUN}`,
	followUp: `Terugbellen over de factuur ${RUN}`,
	ruud: `Vraag over de hondenbelasting ${RUN}`,
}

const ids: Record<string, string> = {}
let admin: APIRequestContext
let pipelineId = ''

test.use({ storageState: { cookies: [], origins: [] } })
test.describe.configure({ mode: 'serial', timeout: 90_000 })

/**
 * A date relative to today, as the ISO string the schemas store.
 *
 * @param days Days from today (negative is in the past).
 * @param time The UTC time of day, `HH:MM`.
 */
function at(days: number, time = '10:00'): string {
	const day = new Date(Date.now() + days * DAY).toISOString().slice(0, 10)
	return `${day}T${time}:00+00:00`
}

/**
 * Create an object as the admin and remember its id.
 *
 * @param key The name the tests use for it.
 * @param schema The pipelinq schema.
 * @param body The object.
 */
async function make(
	key: string,
	schema: string,
	body: Record<string, unknown>,
): Promise<string> {
	const res = await admin.post(`${OBJECTS}/${schema}`, { data: body })
	expect(
		res.ok(),
		`creating ${key}: ${res.status()} ${await res.text()}`,
	).toBeTruthy()
	const id = (await res.json()).id as string
	ids[key] = id
	return id
}

/**
 * Walk a ticket through its lifecycle, one transition per save.
 *
 * @param id The ticket.
 * @param statuses The statuses to pass through, in order.
 */
async function walk(id: string, statuses: string[]): Promise<void> {
	for (const status of statuses) {
		const res = await admin.patch(`${OBJECTS}/ticket/${id}`, {
			data: { status },
		})
		expect(
			res.ok(),
			`ticket ${id} to ${status}: ${res.status()} ${await res.text()}`,
		).toBeTruthy()
	}
}

/**
 * Make a Nextcloud account for the run.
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
	// Handlers read and work tickets as members of the sales group; outside it
	// their own assigned tickets are not readable and My work counts 0.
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
 * Open My work as a handler at a viewport width.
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
		page
			.getByRole('heading', { name: 'My work', level: 1 })
			.or(page.locator('h1').filter({ hasText: 'My work' }))
			.first(),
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
 * The type chips above the lists (All, Tickets, Leads, Follow-ups).
 *
 * @param page The page.
 */
function lens(page: Page): Locator {
	return page.getByRole('radiogroup', { name: 'Show' })
}

/**
 * The row of a record list that carries a title.
 *
 * @param scope The widget.
 * @param title The title.
 */
function row(scope: Locator, title: string): Locator {
	return scope.getByTestId('cn-record-list-item').filter({ hasText: title })
}

/**
 * The value of one "Your week so far" tile.
 *
 * @param page The page.
 * @param label The tile's label.
 */
async function tile(page: Page, label: string): Promise<string> {
	const card = widget(page, 'my-week')
		.getByTestId('cn-stats-block-grid-stat')
		.filter({
			has: page.locator('.cn-kpi-card__title-text', {
				hasText: new RegExp(`^${label}$`),
			}),
		})
	return (await card.innerText()).replace(/\s+/g, ' ').trim()
}

test.beforeAll(async () => {
	admin = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			...HEADERS,
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
		},
	})
	await provision(MIRA)
	await provision(RUUD)

	pipelineId = await make('pipeline', 'pipeline', {
		title: `Verkoop e2e ${RUN}`,
		stages: [
			{ name: 'Nieuw', order: 1 },
			{ name: 'Voorstel', order: 2 },
			{ name: 'Gewonnen', order: 3, isClosed: true, isWon: true },
		],
	})

	await make('late', 'ticket', {
		ticketType: 'request',
		title: TITLE.late,
		status: 'new',
		priority: 'high',
		assignee: MIRA.id,
		slaDeadline: at(-2),
		channel: 'email',
	})
	await make('today', 'ticket', {
		ticketType: 'complaint',
		title: TITLE.today,
		status: 'new',
		priority: 'normal',
		assignee: MIRA.id,
		slaDeadline: at(0, '20:00'),
		channel: 'phone',
	})
	await make('replied', 'ticket', {
		ticketType: 'request',
		title: TITLE.replied,
		status: 'new',
		priority: 'normal',
		assignee: MIRA.id,
		slaDeadline: at(4),
	})
	await walk(ids.replied, ['awaiting_customer', 'in_progress'])
	await make('noTerm', 'ticket', {
		ticketType: 'request',
		title: TITLE.noTerm,
		status: 'new',
		priority: 'normal',
		assignee: MIRA.id,
	})
	await make('waiting', 'ticket', {
		ticketType: 'request',
		title: TITLE.waiting,
		status: 'new',
		priority: 'normal',
		assignee: MIRA.id,
		slaDeadline: at(3),
	})
	await walk(ids.waiting, ['awaiting_customer'])
	await make('done', 'ticket', {
		ticketType: 'request',
		title: TITLE.done,
		status: 'new',
		priority: 'normal',
		assignee: MIRA.id,
		slaDeadline: at(1),
	})
	await walk(ids.done, ['in_progress', 'completed'])
	await make('lead', 'lead', {
		title: TITLE.lead,
		assignee: MIRA.id,
		pipeline: pipelineId,
		stage: 'Voorstel',
		status: 'open',
		priority: 'urgent',
		value: 5000,
		expectedCloseDate: at(-1).slice(0, 10),
	})
	await make('followUp', 'crmTask', {
		subject: TITLE.followUp,
		type: 'callbackRequest',
		assigneeUserId: MIRA.id,
		deadline: at(3, '09:00'),
	})

	await make('ruud', 'ticket', {
		ticketType: 'request',
		title: TITLE.ruud,
		status: 'new',
		priority: 'normal',
		assignee: RUUD.id,
	})
})

test.afterAll(async () => {
	if (admin === undefined) {
		return
	}
	const schemaOf: Record<string, string> = {
		pipeline: 'pipeline',
		lead: 'lead',
		followUp: 'crmTask',
	}
	for (const [key, id] of Object.entries(ids).reverse()) {
		await admin
			.delete(`${OBJECTS}/${schemaOf[key] ?? 'ticket'}/${id}`)
			.catch(() => undefined)
	}
	for (const handler of [MIRA, RUUD]) {
		await admin
			.delete(`/ocs/v2.php/cloud/users/${handler.id}`)
			.catch(() => undefined)
	}
	await admin.dispose()
})

/**
 * @e2e my-work::the-term-is-today-or-has-passed
 * @e2e my-work::overdue-visual-treatment
 */
test('a ticket whose term has passed stands in Answer today, two days overdue in the danger tone', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const answerToday = widget(page, 'my-answer-today')
	await expect(
		answerToday.getByRole('heading', { name: 'Answer today' }),
	).toBeVisible()
	await expect(answerToday).toContainText('deadline is today or has passed')

	const late = row(answerToday, TITLE.late)
	await expect(late).toHaveCount(1)
	const due = late.getByTestId('cn-record-list-due')
	await expect(due).toHaveText('2 days overdue')
	await expect(due).toHaveClass(/cn-record-list__due--danger/)
	// The other groups do not carry it.
	await expect(row(widget(page, 'my-waiting-on-me'), TITLE.late)).toHaveCount(0)
	await expect(
		row(widget(page, 'my-waiting-on-customer'), TITLE.late),
	).toHaveCount(0)
})

/**
 * @e2e my-work::due-today-is-not-overdue
 */
test('a ticket due today stands in Answer today without "overdue"', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const today = row(widget(page, 'my-answer-today'), TITLE.today)
	await expect(today).toHaveCount(1)
	const due = today.getByTestId('cn-record-list-due')
	await expect(due).toBeVisible()
	await expect(due).not.toContainText('overdue')
	await expect(due).not.toHaveClass(/cn-record-list__due--danger/)
})

/**
 * @e2e my-work::the-customer-has-to-act
 */
test('a ticket waiting on the customer stands in Waiting on the customer', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const group = widget(page, 'my-waiting-on-customer')
	await expect(
		group.getByRole('heading', { name: 'Waiting on the customer' }),
	).toBeVisible()
	await expect(group).toContainText('nothing to do until they reply')
	await expect(row(group, TITLE.waiting)).toHaveCount(1)
	await expect(row(widget(page, 'my-answer-today'), TITLE.waiting)).toHaveCount(0)
	await expect(row(widget(page, 'my-waiting-on-me'), TITLE.waiting)).toHaveCount(0)
})

/**
 * @e2e my-work::the-customer-has-reacted
 * @e2e my-work::an-item-without-a-term
 * @e2e my-work::items-without-due-date-positioning
 */
test('a ticket the customer answered and a ticket without a term stand in Waiting on me', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const group = widget(page, 'my-waiting-on-me')
	await expect(group.getByRole('heading', { name: 'Waiting on me' })).toBeVisible()
	await expect(group).toContainText('the customer has replied')

	await expect(row(group, TITLE.replied)).toHaveCount(1)
	const noTerm = row(group, TITLE.noTerm)
	await expect(noTerm).toHaveCount(1)
	await expect(noTerm.getByTestId('cn-record-list-due')).toHaveText('No due date')
	await expect(row(widget(page, 'my-answer-today'), TITLE.noTerm)).toHaveCount(0)
	await expect(
		row(widget(page, 'my-waiting-on-customer'), TITLE.replied),
	).toHaveCount(0)
})

/**
 * @e2e my-work::a-lead-and-a-follow-up-stand-in-the-lists-with-the-tickets
 */
test('a lead closing yesterday stands with the tickets in Answer today, the follow-up in Waiting on me', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const answerToday = widget(page, 'my-answer-today')
	const lead = row(answerToday, TITLE.lead)
	await expect(lead).toHaveCount(1)
	await expect(lead.locator('.cn-status-badge')).toHaveText('Lead')
	await expect(
		row(answerToday, TITLE.late).locator('.cn-status-badge'),
	).toHaveText('Request')

	const followUp = row(widget(page, 'my-waiting-on-me'), TITLE.followUp)
	await expect(followUp).toHaveCount(1)
	await expect(followUp.locator('.cn-status-badge')).toHaveText('Follow-up')
})

/**
 * @e2e my-work::the-phone-groups-by-due
 */
test('at 375px one list groups the items by due: Overdue, then This week', async ({
	page,
}) => {
	await openMyWork(page, MIRA, 375)
	const list = widget(page, 'my-items-phone')
	await expect(list).toBeVisible()
	// The wide groups are not drawn on a phone.
	await expect(widget(page, 'my-answer-today')).toHaveCount(0)

	const text = (await list.innerText()).replace(/\s+/g, ' ')
	const overdue = text.search(/overdue/i)
	const thisWeek = text.search(/this week/i)
	expect(overdue, 'an Overdue heading').toBeGreaterThanOrEqual(0)
	expect(thisWeek, 'a This week heading after Overdue').toBeGreaterThan(overdue)
	for (const late of [TITLE.late, TITLE.lead]) {
		const where = text.indexOf(late)
		expect(where, `${late} under Overdue`).toBeGreaterThan(overdue)
		expect(where, `${late} before This week`).toBeLessThan(thisWeek)
	}
	expect(
		text.indexOf(TITLE.followUp),
		'the follow-up under This week',
	).toBeGreaterThan(thisWeek)
})

/**
 * @e2e my-work::only-open-items-by-default
 *
 * Not anchored to toggle-to-show-completed-items: the completed row is listed
 * but drawn like an open one, and the scenario asks for it to stand out
 * (muted or with a completed badge). See the run log.
 */
test('a completed ticket is left out until Show completed is switched on', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	await expect(row(widget(page, 'my-waiting-on-me'), TITLE.noTerm)).toHaveCount(1)
	await expect(page.getByText(TITLE.done)).toHaveCount(0)

	await page.getByText('Show completed', { exact: true }).click()
	await expect(page).toHaveURL(/done=/)
	await expect(
		page
			.locator('[data-cn-widget-id^="my-"]')
			.getByTestId('cn-record-list-item')
			.filter({ hasText: TITLE.done }),
	).toHaveCount(1, { timeout: 15_000 })
})

/**
 * @e2e my-work::item-count-display
 */
test('the header and the type chips count the open work', async ({ page }) => {
	await openMyWork(page, MIRA)
	// Five open tickets (the completed one is not counted), one lead, one follow-up.
	await expect(
		page.getByText(
			/seven items are with you: five tickets, one lead and one follow-up/,
		),
	).toBeVisible()
	const chips = lens(page)
	for (const [label, count] of [
		['All', '7'],
		['Tickets', '5'],
		['Leads', '1'],
		['Follow-ups', '1'],
	]) {
		await expect(
			chips.getByRole('radio', { name: `${label} ${count}`, exact: true }),
		).toHaveCount(1)
	}
})

/**
 * @e2e my-work::an-assigned-complaint-shows-up
 */
test('a complaint and a request of the handler both stand under Tickets, each with its own type badge', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	await lens(page).getByRole('radio', { name: 'Tickets 5', exact: true }).click()
	await expect(page).toHaveURL(/lens=/)

	const today = widget(page, 'my-answer-today')
	const complaint = row(today, TITLE.today)
	const req = row(today, TITLE.late)
	await expect(complaint).toHaveCount(1, { timeout: 15_000 })
	await expect(req).toHaveCount(1)
	await expect(complaint.locator('.cn-status-badge')).toHaveText('Complaint')
	await expect(req.locator('.cn-status-badge')).toHaveText('Request')
	// The Tickets lens leaves the lead of the same group out.
	await expect(row(today, TITLE.lead)).toHaveCount(0)
})

/**
 * @e2e my-work::click-item-to-navigate
 */
test('a row opens its ticket or lead', async ({ page }) => {
	await openMyWork(page, MIRA)
	await row(widget(page, 'my-waiting-on-me'), TITLE.noTerm)
		.getByRole('link')
		.click()
	await expect(page).toHaveURL(new RegExp(`/tickets/${ids.noTerm}`))
	await expect(
		page.getByText(TITLE.noTerm).locator('visible=true').first(),
	).toBeVisible({ timeout: 30_000 })

	await page.goBack()
	await row(widget(page, 'my-answer-today'), TITLE.lead).getByRole('link').click()
	await expect(page).toHaveURL(new RegExp(`/leads/${ids.lead}`))
	await expect(
		page.getByText(TITLE.lead).locator('visible=true').first(),
	).toBeVisible({ timeout: 30_000 })
})

/**
 * @e2e my-work::empty-group-behavior
 */
test('a group with nothing in it is not drawn', async ({ page }) => {
	await openMyWork(page, RUUD)
	await expect(row(widget(page, 'my-waiting-on-me'), TITLE.ruud)).toHaveCount(1)
	await expect(widget(page, 'my-answer-today')).toHaveCount(0)
	await expect(widget(page, 'my-waiting-on-customer')).toHaveCount(0)
	await expect(page.getByRole('heading', { name: 'Answer today' })).toHaveCount(0)
})

/**
 * @e2e my-work::filter-with-empty-result
 */
test('the Leads filter on a workload without leads says so', async ({ page }) => {
	await openMyWork(page, RUUD)
	await lens(page).getByText('Leads', { exact: true }).click()
	await expect(page).toHaveURL(/lens=leads/)
	await expect(widget(page, 'my-leads')).toContainText('No leads assigned to you')
	// The ticket groups follow the filter: the only ticket's group is gone.
	await expect(widget(page, 'my-waiting-on-me')).toHaveCount(0)
})

/**
 * @e2e my-work::a-week-with-nothing-answered-yet
 */
test('a week with nothing answered reads 0 answered and a dash for the answer time', async ({
	page,
}) => {
	await openMyWork(page, RUUD)
	const week = widget(page, 'my-week')
	await expect(
		week.getByRole('heading', { name: 'Your week so far' }),
	).toBeVisible()
	expect(await tile(page, 'Answered')).toMatch(/^Answered 0\b/)
	expect(await tile(page, 'Average answer time')).toMatch(
		/^Average answer time [-–] /,
	)
	expect(await tile(page, 'Average answer time')).not.toMatch(/0 days/)
	await expect(week.getByTestId('cn-stats-block-grid-stat')).toHaveCount(4)
	await expect(week.locator('[class*="error"], [class*="danger"]')).toHaveCount(0)
})

/**
 * @e2e my-work::a-filter-does-not-change-the-week
 */
test('the type filter narrows the list and leaves the week tiles as they were', async ({
	page,
}) => {
	await openMyWork(page, MIRA)
	const labels = [
		'Answered',
		'Within the deadline',
		'Average answer time',
		'Converted to a case',
	]
	await expect(widget(page, 'my-week')).toContainText('Answered')
	const before = await Promise.all(labels.map((label) => tile(page, label)))

	await lens(page).getByText('Leads', { exact: true }).click()
	await expect(page).toHaveURL(/lens=leads/)
	await expect(row(widget(page, 'my-leads'), TITLE.lead)).toHaveCount(1)
	await expect(widget(page, 'my-waiting-on-me')).toHaveCount(0)

	const after = await Promise.all(labels.map((label) => tile(page, label)))
	expect(after).toEqual(before)
})
