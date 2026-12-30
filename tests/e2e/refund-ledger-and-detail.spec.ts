/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund ledger (/pos/refunds) shows each refund's date, its original
 * transaction by receipt number and its reason by label, and the refund
 * detail shows the same two, not an id or a slug. Runs against the seeded POS
 * demo data: RET-2026-0001 is a completed refund of TXN-2026-0001 for the
 * reason "Damaged" (stored as the slug `reason-damaged`).
 *
 * Not run yet: written without a Nextcloud stack, so the first run on a stack
 * may need a selector adjusted.
 *
 * @spec openspec/specs/pos-refund-return/spec.md
 */

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const AUTH = {
	Authorization: 'Basic ' + Buffer.from('admin:admin').toString('base64'),
	'OCS-APIRequest': 'true',
}

// @e2e pos-refund-return::20-display-refund-list-with-key-columns
test('the refund ledger shows the date, the receipt number and the reason label', async ({
	page,
}) => {
	await gotoAppRoute(page, '/pos/refunds')
	const row = page.getByRole('row').filter({ hasText: 'RET-2026-0001' })
	await expect(row).toBeVisible({ timeout: 20000 })

	await expect(
		page.getByRole('columnheader', { name: 'Created' }),
	).toBeVisible()
	await expect(row).toContainText('TXN-2026-0001')
	await expect(row).toContainText('Damaged')
	await expect(row).not.toContainText('reason-damaged')
})

// @e2e pos-refund-return::24-view-refund-detail
test('the refund detail shows the receipt number and the reason label', async ({
	page,
	request,
}) => {
	const res = await request.get(`${OBJECTS}/posRefund?_limit=200`, {
		headers: AUTH,
	})
	expect(res.ok()).toBeTruthy()
	const refund = ((await res.json()).results as Array<Record<string, any>>).find(
		(r) => r.reference === 'RET-2026-0001',
	)
	expect(refund, 'RET-2026-0001 in the demo seed').toBeTruthy()

	await gotoAppRoute(page, `/pos/refunds/${refund!.id}`)
	const context = page
		.locator('.cn-widget-wrapper, .cn-detail-card')
		.filter({ hasText: 'Original sale and reason' })
	await expect(context).toBeVisible({ timeout: 20000 })
	await expect(context).toContainText('TXN-2026-0001')
	await expect(context).toContainText('Damaged')
	await expect(context).not.toContainText('reason-damaged')
})
