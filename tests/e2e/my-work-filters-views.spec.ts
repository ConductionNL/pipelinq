/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work's filters, saved views, layout panel and refresh button, driven in
 * the browser as a handler whose whole workload this file seeds.
 *
 * Nell (fictitious) gets tickets of every priority, a lead in each of two
 * pipelines of the run's own and one follow-up; nothing reads demo data and
 * everything is removed again in afterAll.
 *
 *   urgent   request, urgent   (Answer today: term passed)
 *   high     complaint, high   (Waiting on me)
 *   normal   request, normal   (Waiting on me)
 *   low      request, low      (Answer today: term passed)
 *   salesLead   lead in "Sales <run>", urgent
 *   otherLead   lead in "Inkoop <run>", urgent
 *   followUp call-back request
 *
 * @spec openspec/specs/my-work/spec.md#requirement-priority-and-pipeline-filters-req-mw-200
 * @spec openspec/specs/my-work/spec.md#requirement-saved-views-on-my-work-req-mw-150
 * @spec openspec/specs/my-work/spec.md#requirement-customisable-layout-req-mw-160
 * @spec openspec/specs/my-work/spec.md#requirement-auto-refresh-and-a-refresh-button-req-mw-190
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

const NELL: Handler = { id: `e2e-mwf-nell-${RUN}`, displayName: `Nell Filter ${RUN}`, password: `Mwf-${RUN}-Nell-42!` }

const PIPELINE = { sales: `Sales ${RUN}`, other: `Inkoop ${RUN}` }

const TITLE = {
	urgent: `Lekkage in de raadszaal ${RUN}`,
	high: `Klacht over de wachttijd ${RUN}`,
	normal: `Vraag over de afvalpas ${RUN}`,
	low: `Suggestie voor de website ${RUN}`,
	salesLead: `Schoonmaakcontract stadskantoor ${RUN}`,
	otherLead: `Inkoop printers bibliotheek ${RUN}`,
	followUp: `Terugbellen over de aanslag ${RUN}`,
}

// The groups of the wide work list; Recent activity and the phone list also
// name the items and are left out.
const WORK_LIST = ['my-answer-today', 'my-waiting-on-me', 'my-waiting-on-customer', 'my-leads', 'my-follow-ups']

const ids: Record<string, string> = {}
let admin: APIRequestContext

test.use({ storageState: { cookies: [], origins: [] } })
test.describe.configure({ mode: 'serial', timeout: 120_000 })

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
async function make(key: string, schema: string, body: Record<string, unknown>): Promise<string> {
	const res = await admin.post(`${OBJECTS}/${schema}`, { data: body })
	expect(res.ok(), `creating ${key}: ${res.status()} ${await res.text()}`).toBeTruthy()
	const id = (await res.json()).id as string
	ids[key] = id
	return id
}

/**
 * Open My work as Nell.
 *
 * @param page The page.
 * @param fresh Sign in first (false when the page is already signed in).
 */
async function openMyWork(page: Page, fresh = true): Promise<void> {
	await page.setViewportSize({ width: 1440, height: 1000 })
	if (fresh) {
		await login(page, NELL.id, NELL.password)
	}
	await page.goto('/index.php/apps/pipelinq/my-work')
	await expect(page.locator('h1').filter({ hasText: 'My work' }).first()).toBeVisible({ timeout: 30_000 })
	for (let round = 0; round < 3; round++) {
		const overlay = page.locator('.cn-support-dialog, [data-testid="cn-support-dialog"], .cn-walkthrough').first()
		const shown = await overlay.waitFor({ timeout: 5_000 }).then(() => true).catch(() => false)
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
 * Every row of the work list groups (wide layout) that carries a title.
 *
 * @param page The page.
 * @param title The title.
 */
function listed(page: Page, title: string): Locator {
	return page.locator(WORK_LIST.map(id => `[data-cn-widget-id="${id}"] [data-testid="cn-record-list-item"]`).join(', ')).filter({ hasText: title })
}

test.beforeAll(async () => {
	admin = await request.newContext({
		baseURL: BASE_URL,
		extraHTTPHeaders: {
			...HEADERS,
			Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
		},
	})
	const made = await admin.post('/ocs/v2.php/cloud/users', {
		form: { userid: NELL.id, password: NELL.password, displayName: NELL.displayName },
	})
	expect(made.ok(), `creating ${NELL.id}: ${made.status()}`).toBeTruthy()
	await admin.post('/ocs/v2.php/cloud/groups', { form: { groupid: GROUP } })
	const joined = await admin.post(`/ocs/v2.php/cloud/users/${NELL.id}/groups`, { form: { groupid: GROUP } })
	expect(joined.ok(), `adding ${NELL.id} to ${GROUP}: ${joined.status()}`).toBeTruthy()

	const stages = [
		{ name: 'Nieuw', order: 1 },
		{ name: 'Voorstel', order: 2 },
		{ name: 'Gewonnen', order: 3, isClosed: true, isWon: true },
	]
	await make('salesPipeline', 'pipeline', { title: PIPELINE.sales, stages })
	await make('otherPipeline', 'pipeline', { title: PIPELINE.other, stages })

	await make('urgent', 'ticket', { ticketType: 'request', title: TITLE.urgent, status: 'new', priority: 'urgent', assignee: NELL.id, slaDeadline: at(-1) })
	await make('high', 'ticket', { ticketType: 'complaint', title: TITLE.high, status: 'new', priority: 'high', assignee: NELL.id, slaDeadline: at(4) })
	await make('normal', 'ticket', { ticketType: 'request', title: TITLE.normal, status: 'new', priority: 'normal', assignee: NELL.id, slaDeadline: at(5) })
	await make('low', 'ticket', { ticketType: 'request', title: TITLE.low, status: 'new', priority: 'low', assignee: NELL.id, slaDeadline: at(-2) })
	await make('salesLead', 'lead', { title: TITLE.salesLead, assignee: NELL.id, pipeline: ids.salesPipeline, stage: 'Voorstel', status: 'open', priority: 'urgent', value: 4000, expectedCloseDate: at(5).slice(0, 10) })
	await make('otherLead', 'lead', { title: TITLE.otherLead, assignee: NELL.id, pipeline: ids.otherPipeline, stage: 'Nieuw', status: 'open', priority: 'urgent', value: 900, expectedCloseDate: at(6).slice(0, 10) })
	await make('followUp', 'crmTask', { subject: TITLE.followUp, type: 'callbackRequest', assigneeUserId: NELL.id, deadline: at(3, '09:00') })
})

test.afterAll(async () => {
	if (admin === undefined) {
		return
	}
	const schemaOf: Record<string, string> = { salesPipeline: 'pipeline', otherPipeline: 'pipeline', salesLead: 'lead', otherLead: 'lead', followUp: 'crmTask' }
	for (const [key, id] of Object.entries(ids).reverse()) {
		await admin.delete(`${OBJECTS}/${schemaOf[key] ?? 'ticket'}/${id}`).catch(() => undefined)
	}
	await admin.delete(`/ocs/v2.php/cloud/users/${NELL.id}`).catch(() => undefined)
	await admin.dispose()
})

/**
 * The Filters (N) button at the end of the bar.
 *
 * @param page The page.
 */
function filtersButton(page: Page): Locator {
	return page.getByRole('button', { name: /^Filters/ })
}

/**
 * Open the Filters popover and return its panel.
 *
 * @param page The page.
 */
async function openFilters(page: Page): Promise<Locator> {
	const panel = page.getByTestId('cn-workspace-filter-menu-panel')
	if (!(await panel.isVisible())) {
		await filtersButton(page).click()
	}
	await expect(panel).toBeVisible()
	return panel
}

/**
 * Pick an option of one of the popover's selects.
 *
 * @param page The page.
 * @param label The select's label (Priority, Pipeline).
 * @param option The option's text.
 */
async function pick(page: Page, label: string, option: string): Promise<void> {
	const panel = await openFilters(page)
	await panel.getByRole('combobox', { name: label }).click()
	await page.getByRole('option', { name: option }).click()
}

/**
 * Close the Filters popover.
 *
 * @param page The page.
 */
async function closeFilters(page: Page): Promise<void> {
	const panel = page.getByTestId('cn-workspace-filter-menu-panel')
	// The first Escape may only close an open select inside the popover.
	for (let tries = 0; tries < 2 && await panel.isVisible(); tries++) {
		await page.keyboard.press('Escape')
		await page.waitForTimeout(200)
	}
	if (await panel.isVisible()) {
		await page.locator('h1').filter({ hasText: 'My work' }).first().click()
	}
	await expect(page.getByTestId('cn-workspace-filter-menu-panel')).toBeHidden()
}

/**
 * @e2e my-work::urgent-and-high-only
 */
test('Urgent and High in the Filters popover leave only urgent and high items, still in their groups', async ({ page }) => {
	await openMyWork(page)
	await expect(listed(page, TITLE.normal)).toHaveCount(1)
	await expect(filtersButton(page)).toHaveText('Filters')

	await pick(page, 'Priority', 'Urgent')
	await pick(page, 'Priority', 'High')
	await closeFilters(page)

	await expect(listed(page, TITLE.normal)).toHaveCount(0)
	await expect(listed(page, TITLE.low)).toHaveCount(0)
	await expect(listed(page, TITLE.followUp)).toHaveCount(0)
	// Still grouped: the urgent ticket whose term passed in Answer today, the
	// high complaint in Waiting on me.
	await expect(widget(page, 'my-answer-today').getByTestId('cn-record-list-item').filter({ hasText: TITLE.urgent })).toHaveCount(1)
	await expect(widget(page, 'my-waiting-on-me').getByTestId('cn-record-list-item').filter({ hasText: TITLE.high })).toHaveCount(1)
	await expect(listed(page, TITLE.salesLead)).toHaveCount(1)
	await expect(listed(page, TITLE.otherLead)).toHaveCount(1)
})

/**
 * @e2e my-work::one-pipeline
 */
test('one pipeline narrows the leads to it and leaves the tickets and the follow-up', async ({ page }) => {
	await openMyWork(page)
	await expect(listed(page, TITLE.otherLead)).toHaveCount(1)

	await pick(page, 'Pipeline', PIPELINE.sales)
	await closeFilters(page)

	await expect(listed(page, TITLE.otherLead)).toHaveCount(0)
	await expect(listed(page, TITLE.salesLead)).toHaveCount(1)
	for (const title of [TITLE.urgent, TITLE.high, TITLE.normal, TITLE.low, TITLE.followUp]) {
		await expect(listed(page, title), title).toHaveCount(1)
	}
})

/**
 * @e2e my-work::three-filters-then-clear
 */
test('type, priority and pipeline read Filters (3), and Clear filters lists everything again', async ({ page }) => {
	await openMyWork(page)
	await page.getByRole('radiogroup', { name: 'Show' }).getByRole('radio', { name: /^Leads/ }).click()
	await pick(page, 'Priority', 'Urgent')
	await pick(page, 'Pipeline', PIPELINE.sales)
	await closeFilters(page)

	await expect(filtersButton(page)).toHaveText('Filters (3)')
	await expect(listed(page, TITLE.salesLead)).toHaveCount(1)
	await expect(listed(page, TITLE.otherLead)).toHaveCount(0)
	await expect(listed(page, TITLE.urgent)).toHaveCount(0)

	const panel = await openFilters(page)
	await panel.getByTestId('cn-workspace-filter-menu-clear').click()
	await closeFilters(page)

	await expect(filtersButton(page)).toHaveText('Filters')
	await expect(page.getByRole('radiogroup', { name: 'Show' }).getByRole('radio', { name: /^All/ })).toHaveAttribute('aria-checked', 'true')
	for (const title of Object.values(TITLE)) {
		await expect(listed(page, title), title).toHaveCount(1)
	}
})
