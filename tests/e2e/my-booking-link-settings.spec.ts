/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My booking link as a declared settings page (pipelinq#7000): the page
 * renders its three sections, the link section mounts inside it, and the
 * choices section loads from and saves to the booking link choices endpoint.
 *
 * @spec openspec/changes/declarative-pages-mixed-2-my-booking-link/specs/appointment-booking/spec.md#requirement-my-booking-link-is-a-declared-settings-page
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	assertAppShellServed,
	dismissSupportDialog,
	dismissWalkthrough,
} from './helpers/pipelinq.ts'

const content = (page: Page) => page.locator('#content-vue')

/**
 * Open the booking link page and clear the first-run overlays.
 *
 * @param page The Playwright page.
 */
async function openBookingLink(page: Page): Promise<void> {
	const response = await page.goto('/apps/pipelinq/booking-link')
	await assertAppShellServed(page, response)
	await expect(page).toHaveURL(/\/booking-link$/, { timeout: 10000 })
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
}

// Scenario: The page is declared, not hand-written
// @e2e appointment-booking::the-page-is-declared-not-hand-written
test('My booking link is a settings page with the link, the choices and the bookings', async ({ page }) => {
	await openBookingLink(page)

	const settings = content(page).locator('[data-testid="cn-settings-page"]').first()
	await expect(settings).toBeVisible({ timeout: 15000 })
	// The link section is the registered BookingLinkSection.
	await expect(settings.locator('[data-testid="my-booking-link-url"]')).toHaveValue(/\/book\//, { timeout: 15000 })
	await expect(settings.locator('[data-testid="my-booking-link-copy"]')).toBeVisible()
	await expect(settings.locator('[data-testid="my-booking-link-mail"]')).toBeVisible()
	// The choices are the endpoint section with one radio group per choice.
	await expect(settings.locator('[data-testid="cn-settings-field-option-duration-30"]')).toBeVisible()
	await expect(settings.locator('[data-testid="cn-settings-field-option-how-desk"]')).toBeVisible()
	// The bookings section is the registered BookedThroughLinkSection.
	await expect(
		settings.locator('[data-testid="my-booking-link-booked"], [data-testid="my-booking-link-booked-none"]').first(),
	).toBeVisible()
})

// Scenario: Every function stays reachable
// @e2e appointment-booking::every-function-stays-reachable
test('a changed choice saves through the choices endpoint and is there after a reload', async ({ page }) => {
	await openBookingLink(page)
	const settings = content(page).locator('[data-testid="cn-settings-page"]').first()
	const option = (value: number) => settings.locator(`[data-testid="cn-settings-field-option-duration-${value}"]`)
	await expect(option(15)).toBeVisible({ timeout: 15000 })

	const before = await page.request.get('/apps/pipelinq/api/booking-link/choices', { headers: { 'OCS-APIRequest': 'true' } })
	const original = (await before.json()).duration
	const target = original === 60 ? 15 : 60

	await option(target).click()
	const saved = page.waitForResponse((r) => r.url().includes('/api/booking-link/choices') && r.request().method() === 'PUT')
	await settings.locator('[data-testid="cn-settings-fields-save"]').first().click()
	expect((await saved).ok()).toBe(true)

	await openBookingLink(page)
	await expect(option(target).locator('input')).toBeChecked({ timeout: 15000 })

	// Put the user's own choice back.
	await page.request.put('/apps/pipelinq/api/booking-link/choices', {
		headers: { 'OCS-APIRequest': 'true' },
		data: { duration: original },
	})
})
