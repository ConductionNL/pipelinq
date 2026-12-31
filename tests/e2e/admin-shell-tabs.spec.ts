/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page shell: the Point of sale tab mounts only its own sections,
 * the stale threshold saves only its own key, and the setup wizard opens
 * again from the admin page with the manifest's steps.
 *
 * @e2e admin-settings::an-admin-opens-the-kassa-tab
 * @e2e admin-settings::changing-the-stale-threshold
 * @e2e admin-settings::running-the-wizard-again
 * @e2e admin-settings::reopen-the-wizard
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const ADMIN = '/index.php/settings/admin/pipelinq'

/**
 * Set the stale threshold, save, and return the body the page sent.
 *
 * @param page The page.
 * @param days The threshold.
 * @return The PUT body.
 */
async function saveStaleThreshold(page: Page, days: string): Promise<unknown> {
	await page.getByLabel('Stale after (days)').fill(days)
	const sent = page.waitForRequest(
		(r) =>
			r.method() === 'PUT' && /\/apps\/pipelinq\/api\/settings$/.test(r.url()),
	)
	await page.getByRole('button', { name: 'Save lead settings' }).click()
	return (await sent).postDataJSON()
}

test.describe('admin shell', () => {
	test('the Point of sale tab reads #pos, shows its sections and mounts no other tab', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#general`)
		await expect(page.locator('h2', { hasText: 'Lead Sources' })).toBeVisible({
			timeout: 30000,
		})

		await page
			.getByTestId('cn-admin-settings-tabs')
			.getByRole('tab', { name: 'Point of sale', exact: true })
			.click()

		await expect(page).toHaveURL(/#pos$/)
		const pos = page.locator('[data-tab="pos"]')
		await expect(
			pos.locator('h2', { hasText: 'Payment providers (PSP)' }),
		).toBeVisible({ timeout: 30000 })
		for (const heading of [
			'Payment methods at the till',
			'VAT rates',
			'Till roles',
			'Till staff',
		]) {
			await expect(pos.locator('h2', { hasText: heading })).toBeVisible()
		}
		await expect(
			pos.getByRole('link', { name: 'Open customer lookup at the till' }),
		).toBeVisible()
		for (const other of [
			'general',
			'connections',
			'integrations',
			'pos-lookup',
			'marketing',
			'portal',
		]) {
			await expect(page.locator(`[data-tab="${other}"] > *`)).toHaveCount(0)
		}
	})

	test('changing the stale threshold sends only that key', async ({ page }) => {
		await page.goto(`${ADMIN}#general`)
		await expect(page.getByLabel('Stale after (days)')).toBeVisible({
			timeout: 30000,
		})

		// A value other than the stored one, so there is a change to save.
		const next =
			(await page.getByLabel('Stale after (days)').inputValue()) === '21'
				? 22
				: 21
		expect(await saveStaleThreshold(page, String(next))).toEqual({
			lead_stale_threshold_days: next,
		})
		await page.reload()
		await expect(page.getByLabel('Stale after (days)')).toHaveValue(
			String(next),
			{ timeout: 30000 },
		)

		// Back to the default, so other specs see the usual staleness.
		expect(await saveStaleThreshold(page, '14')).toEqual({
			lead_stale_threshold_days: 14,
		})
	})

	test('Run setup wizard opens the first-run wizard with its steps, and closing it stays on the admin page', async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#general`)
		const run = page.getByRole('button', { name: /setup wizard/i }).first()
		await expect(run).toBeVisible({ timeout: 30000 })

		await run.click()

		const wizard = page
			.getByRole('dialog')
			.filter({ hasText: 'Set up Pipelinq' })
		await expect(wizard).toBeVisible({ timeout: 15000 })
		await expect(wizard).toContainText('step 1 of 7')
		await expect(wizard).toContainText('Welcome to Pipelinq')

		await page.keyboard.press('Escape')
		await expect(wizard).toBeHidden({ timeout: 10000 })
		await expect(page).toHaveURL(/\/settings\/admin\/pipelinq/)
		await expect(page.getByLabel('Stale after (days)')).toBeVisible()
	})
})
