/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My work's filters sit behind one Filters button (my-work-roadmap REQ-MW-200,
 * board PqMyWork's Filters menu).
 *
 *   @e2e my-work::filters-behind-one-button
 *
 * The bar holds the lens chips, Show completed, the sorting and a Filters
 * button; Priority and Pipeline open in its popover. Picking a priority counts
 * on the button and lands in the address; Clear filters empties it again.
 *
 * @spec openspec/changes/archive/2026-11-25-my-work-roadmap/specs/my-work/spec.md
 */

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../../helpers/pipelinq.ts'

test('Priority and Pipeline open from the Filters button, which counts them', async ({
	page,
}) => {
	await gotoAppRoute(page, '/my-work')
	const content = page.locator('#content-vue')
	const button = content.getByTestId('cn-workspace-filter-menu-button')
	await expect(button).toHaveText('Filters')
	// The bar keeps one row: no Priority or Pipeline select beside the sorting.
	await expect(content.getByTestId('cn-workspace-filter-menu-panel')).toHaveCount(
		0,
	)

	await button.click()
	const panel = page.getByTestId('cn-workspace-filter-menu-panel')
	await expect(panel).toBeVisible()
	await expect(panel.getByText('Priority', { exact: true }).first()).toBeVisible()
	await expect(panel.getByText('Pipeline', { exact: true }).first()).toBeVisible()
	await expect(panel.getByTestId('cn-workspace-filter-menu-clear')).toBeDisabled()

	await panel.locator('.v-select').first().click()
	await page.getByRole('option', { name: 'Urgent' }).click()
	await expect(button).toHaveText('Filters (1)')
	await expect(page).toHaveURL(/[?&]priority=urgent/)

	// Picking an option keeps the popover open (the option list opens inside it).
	await expect(panel).toBeVisible()
	await panel.getByTestId('cn-workspace-filter-menu-clear').click()
	await expect(button).toHaveText('Filters')
	await expect(page).not.toHaveURL(/[?&]priority=/)
})
