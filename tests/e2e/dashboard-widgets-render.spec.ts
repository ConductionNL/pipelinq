/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each pipelinq widget on Nextcloud's own dashboard draws its panel and mounts
 * its component: the list widgets render their table, the create widgets their
 * form. Find Client has its own keyboard spec (dashboard-widget-keyboard).
 *
 * The widgets go on the dashboard of a user made for this run, never the
 * admin's: other specs set the admin's layout, and two runs changing one
 * layout at the same time would take each other's widgets away. The user is
 * removed afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { login } from './helpers/auth.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const USER = `e2e-widgets-${RUN}`
const PASSWORD = `Pw-${RUN}-x9!Long`

/** Each widget: the component, its dashboard id, its panel title and what it mounts. */
const WIDGETS = [
	{
		component: 'CreateLeadWidget',
		id: 'pipelinq_create_lead_widget',
		title: 'Create Lead',
		mounts: '.create-lead-widget',
	},
	{
		component: 'StartRequestWidget',
		id: 'pipelinq_start_request_widget',
		title: 'Start Request',
		mounts: '.start-request-widget',
	},
	{
		component: 'MyLeadsWidget',
		id: 'pipelinq_my_leads_widget',
		title: 'My Leads',
		mounts: '.cn-table-container',
	},
	{
		component: 'DealsOverviewWidget',
		id: 'pipelinq_deals_overview_widget',
		title: 'Deals overview',
		mounts: '.cn-table-container',
	},
	{
		component: 'RecentActivitiesWidget',
		id: 'pipelinq_recent_activities_widget',
		title: 'Recent Activities',
		mounts: '.cn-table-container',
	},
]

let api: APIRequestContext

/**
 * Put the given widgets on the dashboard of the signed-in user.
 *
 * @param page A page on the Nextcloud origin.
 * @param layout The widget ids.
 * @return Nothing.
 */
async function setLayout(page: Page, layout: string[]): Promise<void> {
	const failure = await page.evaluate(async (wanted) => {
		const post = await fetch('/ocs/v2.php/apps/dashboard/api/v3/layout', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'OCS-APIRequest': 'true',
				requesttoken: (window as any).OC.requestToken,
			},
			body: JSON.stringify({ layout: wanted }),
		})
		return post.ok ? '' : `layout refused: ${post.status}`
	}, layout)
	expect(failure).toBe('')
}

test.use({ storageState: { cookies: [], origins: [] } })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { ...ADMIN, send: 'always' },
		extraHTTPHeaders: OCS,
	})
	const made = await api.post('/ocs/v2.php/cloud/users', {
		form: { userid: USER, password: PASSWORD, displayName: 'Widget Tester' },
	})
	expect(made.ok(), `creating user ${USER}: ${made.status()}`).toBeTruthy()
})

test.afterAll(async () => {
	await api.delete(`/ocs/v2.php/cloud/users/${USER}`).catch(() => undefined)
	await api.dispose()
})

test('each pipelinq dashboard widget draws its panel and mounts its component', async ({
	page,
}) => {
	test.setTimeout(180_000)
	await login(page, USER, PASSWORD)
	await page.goto('/index.php/apps/dashboard/')
	await setLayout(
		page,
		WIDGETS.map((widget) => widget.id),
	)
	await page.goto('/index.php/apps/dashboard/')

	for (const widget of WIDGETS) {
		const panel = page.locator('.panel').filter({
			has: page.getByRole('heading', {
				name: new RegExp(`^${widget.title}$`, 'i'),
			}),
		})
		await expect
			.soft(panel, `${widget.component}: its panel`)
			.toBeVisible({ timeout: 45_000 })
		await expect
			.soft(
				panel.locator(widget.mounts).first(),
				`${widget.component}: mounts ${widget.mounts}`,
			)
			.toBeVisible({ timeout: 45_000 })
	}
})
