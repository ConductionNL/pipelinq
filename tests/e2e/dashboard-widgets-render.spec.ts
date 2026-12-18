/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each pipelinq widget on Nextcloud's own dashboard draws its panel and mounts
 * its component: the list widgets render their table, the create widgets their
 * form. Find Client has its own keyboard spec (dashboard-widget-keyboard).
 *
 * The widget is put on the admin's dashboard through the dashboard layout
 * endpoint, and Nextcloud's default layout is put back afterwards.
 */
import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

/** Nextcloud's own default dashboard layout, put back after the run. */
const DEFAULT_LAYOUT = 'recommendations,spreed,mail,calendar'

/** Each widget: the component, its dashboard id, its panel title and what it mounts. */
const WIDGETS = [
	{ component: 'CreateLeadWidget', id: 'pipelinq_create_lead_widget', title: 'Create Lead', mounts: '.create-lead-widget' },
	{ component: 'StartRequestWidget', id: 'pipelinq_start_request_widget', title: 'Start Request', mounts: '.start-request-widget' },
	{ component: 'MyLeadsWidget', id: 'pipelinq_my_leads_widget', title: 'My Leads', mounts: '.cn-table-container' },
	{ component: 'DealsOverviewWidget', id: 'pipelinq_deals_overview_widget', title: 'Deals overview', mounts: '.cn-table-container' },
	{ component: 'RecentActivitiesWidget', id: 'pipelinq_recent_activities_widget', title: 'Recent Activities', mounts: '.cn-table-container' },
]

/**
 * Put the given widgets on the dashboard of the signed-in user.
 *
 * @param page A page on the Nextcloud origin.
 * @param layout The comma separated widget ids.
 * @return Nothing.
 */
async function setLayout(page: Page, layout: string): Promise<void> {
	const failure = await page.evaluate(async (wanted) => {
		const post = await fetch('/ocs/v2.php/apps/dashboard/api/v3/layout', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'OCS-APIRequest': 'true',
				requesttoken: (window as any).OC.requestToken,
			},
			body: JSON.stringify({ layout: wanted.split(',') }),
		})
		return post.ok ? '' : `layout refused: ${post.status}`
	}, layout)
	expect(failure).toBe('')
}

test.describe('pipelinq dashboard widgets render', () => {
	test.afterEach(async ({ page }) => {
		if (page.url().includes('/apps/dashboard')) {
			await setLayout(page, DEFAULT_LAYOUT)
		}
	})

	for (const widget of WIDGETS) {
		test(`${widget.component} draws its panel and mounts`, async ({ page }) => {
			test.setTimeout(120_000)
			await page.goto('/index.php/apps/dashboard/')
			await setLayout(page, widget.id)
			await page.goto('/index.php/apps/dashboard/')

			const panel = page.locator('.panel').filter({
				has: page.getByRole('heading', { name: widget.title, exact: true }),
			})
			await expect(panel).toBeVisible({ timeout: 45_000 })
			await expect(panel.locator(widget.mounts).first()).toBeVisible({ timeout: 45_000 })
		})
	}
})
