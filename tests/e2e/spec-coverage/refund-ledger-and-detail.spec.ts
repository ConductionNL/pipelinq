/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund ledger (/pos/refunds) and the detail of a completed refund,
 * read in the browser against the seeded POS demo data
 * (RET-2026-0001: completed, one Americano koffie taken back of two, 2.95
 * excl. VAT, 0.27 VAT). Read-only: nothing here writes.
 * Maps to openspec/specs/pos-refund-return/spec.md.
 */

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

// @e2e pos-refund-return::20-display-refund-list-with-key-columns
test('the refund ledger lists each refund with its key columns and links to its detail', async ({
	page,
}) => {
	await gotoAppRoute(page, '/pos/refunds')
	const table = page.locator('[data-testid="cn-index-page"] table').first()
	await expect(table).toBeVisible({ timeout: 20000 })

	const headers = (await table.locator('thead th').allInnerTexts()).map((h) =>
		h.trim(),
	)
	for (const column of [
		'Reference',
		'Original transaction',
		'Refund Amount',
		'Refund reason',
		'Status',
	]) {
		expect(headers, `column ${column}`).toContain(column)
	}

	const row = table.locator('tbody tr').filter({ hasText: 'RET-2026-0001' })
	await expect(row).toBeVisible()
	await expect(row).toContainText('2.95')
	await expect(row).toContainText('completed')
	await expect(
		table.locator('tbody tr').filter({ hasText: 'RET-2026-0002' }),
	).toContainText('pending')

	await row.locator('a').first().click()
	await expect(page).toHaveURL(/\/pos\/refunds\/[0-9a-f-]{36}(\?|$)/)
})

// @e2e pos-refund-return::24-view-refund-detail
test('a completed refund shows its header, the lines taken back and its totals', async ({
	page,
}) => {
	await gotoAppRoute(page, '/pos/refunds')
	const table = page.locator('[data-testid="cn-index-page"] table').first()
	await expect(table).toBeVisible({ timeout: 20000 })
	await table
		.locator('tbody tr')
		.filter({ hasText: 'RET-2026-0001' })
		.locator('a')
		.first()
		.click()

	const content = page.locator('#content-vue')
	await expect(content.getByText('RET-2026-0001').first()).toBeVisible({
		timeout: 20000,
	})
	await expect(content).toContainText('Cashier')
	await expect(content).toContainText('admin')
	await expect(content).toContainText('completed')
	await expect(content).toContainText('Confirmed At')
	await expect(content).toContainText('2026')
	await expect(content).toContainText('Klant zei dat kopje beschadigd was')

	const lines = content
		.locator('table')
		.filter({ hasText: 'Original qty' })
		.first()
	for (const column of [
		'Description',
		'Original qty',
		'Returned qty',
		'Reason',
		'Restock',
		'Refund total',
	]) {
		await expect(lines).toContainText(column)
	}
	const coffee = lines.locator('tr').filter({ hasText: 'Americano koffie' })
	await expect(coffee).toContainText('2')
	await expect(coffee).toContainText('1')

	await expect(content).toContainText('€2.95')
	await expect(content).toContainText('€0.27')
})
