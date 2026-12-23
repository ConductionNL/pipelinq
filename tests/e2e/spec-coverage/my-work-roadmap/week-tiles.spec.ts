/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work, "Your week so far" (REQ-MW-090, board PqMijnWerk). The figures
 * themselves are covered by tests/Unit/Service/Worklist/WeekStatsTest.php;
 * these cases check the card on the live page.
 */

import { expect, test } from '@playwright/test'

const WEEK_CARD = 'Your week so far'

// @e2e openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090 The tiles show the user's own week
test('the week card shows the four tiles', async ({ page }) => {
	await page.goto('/apps/pipelinq/my-work')
	const card = page.locator('section, article, div').filter({ hasText: WEEK_CARD }).last()
	await expect(card).toBeVisible({ timeout: 15000 })
	for (const label of ['Answered', 'Within the deadline', 'Average answer time', 'Turned into a case']) {
		await expect(card).toContainText(label)
	}
})

// @e2e openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090 A week with nothing answered yet
test('the week endpoint answers with numbers or null, never an error', async ({ page }) => {
	const response = await page.request.get('/apps/pipelinq/api/worklist/week-stats', {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(response.status()).toBe(200)
	const week = await response.json()
	expect(typeof week.answered).toBe('number')
	expect(week.averageAnswerDays === null || typeof week.averageAnswerDays === 'number').toBe(true)
})

// @e2e openspec/changes/my-work-roadmap/specs/my-work/spec.md#requirement-kpi-summary-tiles-on-my-work-req-mw-090 A filter does not change the week
test('the week card stays when the type filter narrows to leads', async ({ page }) => {
	await page.goto('/apps/pipelinq/my-work?lens=leads')
	await expect(page.getByText(WEEK_CARD).first()).toBeVisible({ timeout: 15000 })
})
