/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Leads list's Active line and Filter badge read as the PqLeads board
 * ("Actief: Pijplijn: Verkoop ×, Alles wissen", Filter 1). nextcloud-vue change
 * screens-active-filter-line-parity task 4.
 *
 * Pipelinq draws the board's chip from its default pipeline filter
 * (`defaultFilters: { pipeline: '@config.defaultPipeline?' }` in LeadList.vue),
 * a removable filter whose value the Active line names by the pipeline's title.
 * The Open quick filter is the board's selected tab and carries no
 * `activeLabel`, so it adds no chip of its own.
 *
 * Needs the demo seed (a lead pipeline with open leads).
 *
 * @spec openspec/specs/leads-list-board-line/spec.md#requirement-the-leads-list-is-the-board
 */

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

test.describe('Leads: Active line and Filter badge', () => {
	test('the default pipeline is one named, removable chip and the badge counts it', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/leads')

		const chips = page.getByTestId('cn-actions-bar-filter-chip')
		await expect(page.getByTestId('cn-actions-bar-active-label')).toBeVisible({
			timeout: 20000,
		})
		await expect(chips).toHaveCount(1)
		// The pipeline is named by its title, not its id.
		await expect(chips.first()).toHaveText(/^(Pipeline|Pijplijn): \S/)
		await expect(chips.first()).not.toHaveText(/[0-9a-f]{8}-[0-9a-f]{4}-/)
		await expect(page.getByTestId('cn-actions-bar-clear-all')).toBeVisible()
		await expect(page.getByTestId('cn-actions-bar-filter-badge')).toHaveText('1')

		await chips.first().locator('.cn-actions-bar__filter-chip-remove').click()

		await expect(chips).toHaveCount(0)
		await expect(page.getByTestId('cn-actions-bar-active-label')).toHaveCount(0)
		await expect(page.getByTestId('cn-actions-bar-clear-all')).toHaveCount(0)
		await expect(page.getByTestId('cn-actions-bar-filter-badge')).toHaveCount(0)
	})
})
