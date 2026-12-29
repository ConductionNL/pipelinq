/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 behavioral e2e coverage for the decomposed analytics dashboard
 * widgets (openspec/changes/decompose-unified-analytics, REQ-DASH-010).
 * The Unified Analytics mega-panel is gone: four KPI cards + two trend
 * charts render as individual grid widgets, and the reporting period is
 * driven by the dashboard-level date-range header.
 *
 * IA NOTE (commercial-dashboard split): these cross-module analytics KPIs and
 * the leads/requests trend charts now live on the OPERATIONAL overview
 * (`/operational`), not the landing Commercial overview (`/`). Each test
 * therefore deep-links the Operational dashboard via the SPA hash before
 * asserting. The date-chip / refetch behaviour is unchanged by the split.
 */

import { expect, test } from '@playwright/test'
import {
	APP_LOAD_BUDGET_MS,
	assertNoHardError,
	trackPipelinqErrors,
} from '../helpers/pipelinq.ts'

/**
 * Land directly on the Operational overview where these widgets live, so the
 * landing Commercial dashboard's widgets never mount — otherwise their
 * in-flight fetches abort when we route away and surface as spurious "Failed
 * to fetch" console noise.
 *
 * The comment that used to stand here said "we set the SPA hash on the very
 * first navigation, then a reload so the router boots straight onto
 * /operational". The app has routed on HISTORY since #1684, and the code below
 * always did a PATH goto: that goto IS the boot onto `/operational`, and the
 * reload was a second full load doing nothing the first had not.
 */
async function openOperational(page) {
	// The reload is only needed when the app is ALREADY mounted: a same-document
	// route change does not remount the view. On the FIRST navigation of a test
	// the goto IS a full document load and already mounts the target route, so
	// reloading there is a second load spent re-rendering what is on screen:
	// 13 to 23 s on the CI runner, out of a 60 s budget. The same guard, and
	// the same reasoning, as spec-coverage/declarative-view-system.spec.ts.
	//
	// It is read BEFORE the goto on purpose. Read after, page.url() always
	// names the app and the guard is always true, which is a reload that never
	// stops happening dressed up as one that does.
	const alreadyMounted = page.url().includes('/apps/pipelinq')
	await page.goto('/apps/pipelinq/operational', { timeout: APP_LOAD_BUDGET_MS })
	if (alreadyMounted) {
		await page.reload({ timeout: APP_LOAD_BUDGET_MS })
	}
	await expect(page.locator('#app-navigation-vue')).toBeVisible({ timeout: 15000 })
	await page
		.locator('#content-vue')
		.waitFor({ state: 'visible', timeout: 15000 })
		.catch(() => {})
}

// @e2e dashboard::cross-module-kpi-cards-as-individual-dashboard-widgets
// @e2e dashboard::analytics-widget-registration
test('Dashboard: analytics KPIs render as individual widgets, no Unified Analytics panel', async ({
	page,
}) => {
	const errs = trackPipelinqErrors(page)
	await openOperational(page)

	const content = page.locator('#content-vue')
	// Board PqOperations: every analytics figure is its own tile.
	for (const tile of [
		'Lead conversion',
		'Average request turnaround',
		'Contacts',
	]) {
		await expect(
			content.getByRole('region', { name: tile, exact: true }),
		).toBeVisible({
			timeout: 15000,
		})
	}

	await expect(content.getByText('Unified Analytics')).toHaveCount(0)

	await assertNoHardError(page)
	expect(errs(), `pipelinq console errors: ${errs().join(' || ')}`).toEqual([])
})

// @e2e dashboard::period-driven-by-widget-header-date-chips
test('Dashboard: the page Period switch drives the analytics period, no per-widget chips', async ({
	page,
}) => {
	await openOperational(page)

	// Board PqOperations draws one Period switch in the page head; the
	// charts carry no date chip of their own.
	const content = page.locator('#content-vue')
	const period = content.getByRole('group', { name: 'Period', exact: true })
	await expect(period).toBeVisible({ timeout: 15000 })
	await expect(
		period.getByRole('button', { name: 'Last 30 days' }),
	).toHaveAttribute('aria-pressed', 'true')
	await expect(
		page.getByTestId('cn-dashboard-page-date-chip-leads-over-time'),
	).toHaveCount(0)

	const overviewRefetch = page.waitForRequest(
		(req) =>
			req.url().includes('/apps/pipelinq/api/analytics/overview')
			&& req.url().includes('period=week'),
		{ timeout: 15000 },
	)
	await period.getByRole('button', { name: 'Last 7 days' }).click()
	await overviewRefetch
	await expect(
		period.getByRole('button', { name: 'Last 7 days' }),
	).toHaveAttribute('aria-pressed', 'true')
})

test('Dashboard: leads-over-time renders as a chrome-titled chart widget', async ({
	page,
}) => {
	await openOperational(page)

	const content = page.locator('#content-vue')
	await expect(
		content.getByRole('heading', { name: 'Leads over time' }),
	).toBeVisible({ timeout: 15000 })
})

// @e2e dashboard::trend-chart-requests-by-category
test('Dashboard: requests-by-category renders as a chrome-titled chart widget', async ({
	page,
}) => {
	await openOperational(page)

	const content = page.locator('#content-vue')
	await expect(
		content.getByRole('heading', { name: 'Requests by category' }),
	).toBeVisible({ timeout: 15000 })
})
