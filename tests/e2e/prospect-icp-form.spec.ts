/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Find prospects section of the admin page (Marketing and data tab):
 * its fields, loading a saved profile with the KVK key masked, and saving
 * with comma lists turned into arrays and the mask never sent back.
 * The prospect-settings API is served by the test, so the request the form
 * sends and what it shows are asserted exactly.
 *
 * @e2e admin-settings::icp-form-fields
 * @e2e admin-settings::load-existing-icp-settings
 * @e2e admin-settings::save-icp-settings
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const MARKETING = '/index.php/settings/admin/pipelinq#marketing'
const SETTINGS = /\/apps\/pipelinq\/api\/prospect-settings$/

const PROVINCES = [
	'Drenthe',
	'Flevoland',
	'Friesland',
	'Gelderland',
	'Groningen',
	'Limburg',
	'Noord-Brabant',
	'Noord-Holland',
	'Overijssel',
	'Utrecht',
	'Zeeland',
	'Zuid-Holland',
]
const LEGAL_FORMS = [
	'BV',
	'NV',
	'VOF',
	'Eenmanszaak',
	'Stichting',
	'Vereniging',
	'CV',
	'Maatschap',
]

const SAVED = {
	sbiCodes: ['62', '72'],
	employeeCountMin: 10,
	employeeCountMax: 250,
	provinces: ['Utrecht', 'Gelderland'],
	legalForms: ['BV'],
	excludeInactive: false,
	keywords: ['software', 'cloud'],
	kvkApiKey: '***configured***',
	openCorporatesEnabled: true,
}

/**
 * Serve the prospect settings: GET answers `stored`, PUT is recorded.
 *
 * @param page The page.
 * @param stored The settings the GET answers.
 * @return The PUT bodies, in order.
 */
async function serveSettings(
	page: Page,
	stored: object,
): Promise<Array<Record<string, unknown>>> {
	const puts: Array<Record<string, unknown>> = []
	await page.route(SETTINGS, async (route) => {
		if (route.request().method() === 'PUT') {
			puts.push(route.request().postDataJSON())
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({ success: true }),
			})
			return
		}
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify(stored),
		})
	})
	return puts
}

/**
 * A rendered text without its layout whitespace and soft hyphens.
 *
 * @param text The text.
 * @return The text.
 */
const clean = (text: string): string => text.replace(/[\s\u00ad]+/g, ' ').trim()

/**
 * The chosen values of a multi-select, by its combobox label.
 *
 * @param page The page.
 * @param name The combobox's accessible name.
 * @return The chosen values.
 */
async function chosen(page: Page, name: string): Promise<string[]> {
	const select = page
		.locator('.v-select')
		.filter({ has: page.getByRole('combobox', { name }) })
		.first()
	return (await select.locator('.vs__selected').allTextContents()).map(clean)
}

/**
 * The options a multi-select offers, by its combobox label.
 *
 * @param page The page.
 * @param name The combobox's accessible name.
 * @return The option texts.
 */
async function optionsOf(page: Page, name: string): Promise<string[]> {
	await page.getByRole('combobox', { name }).click()
	const options = page.locator('.vs__dropdown-menu [role="option"]')
	await expect(options.first()).toBeVisible()
	const texts = (await options.allTextContents()).map(clean)
	await page.keyboard.press('Escape')
	return texts
}

test.describe('Find prospects admin section', () => {
	test('shows every ICP field with its type and options', async ({ page }) => {
		await serveSettings(page, {})
		await page.goto(MARKETING)

		await expect(page.locator('#prospect-sbi-codes')).toBeVisible({
			timeout: 30000,
		})
		await expect(page.locator('#prospect-employee-count-min')).toHaveAttribute(
			'type',
			'number',
		)
		await expect(page.locator('#prospect-employee-count-max')).toHaveAttribute(
			'type',
			'number',
		)
		await expect(page.locator('#prospect-keywords')).toBeVisible()
		await expect(page.locator('#prospect-kvk-api-key')).toHaveAttribute(
			'type',
			'password',
		)
		await expect(page.locator('#exclude-inactive')).toBeChecked()
		await expect(page.locator('#oc-enabled')).not.toBeChecked()
		expect(await optionsOf(page, 'Provinces')).toEqual(PROVINCES)
		expect(await optionsOf(page, 'Legal Forms')).toEqual(LEGAL_FORMS)
	})

	test('loads a saved profile into the form and shows the KVK key only as configured', async ({
		page,
	}) => {
		const gets: string[] = []
		page.on('request', (r) => {
			if (SETTINGS.test(r.url()) && r.method() === 'GET') gets.push(r.url())
		})
		await serveSettings(page, SAVED)
		await page.goto(MARKETING)

		await expect(page.locator('#prospect-sbi-codes')).toHaveValue('62, 72', {
			timeout: 30000,
		})
		expect(gets.length).toBeGreaterThan(0)
		await expect(page.locator('#prospect-employee-count-min')).toHaveValue('10')
		await expect(page.locator('#prospect-employee-count-max')).toHaveValue('250')
		await expect(page.locator('#prospect-keywords')).toHaveValue(
			'software, cloud',
		)
		await expect(page.locator('#prospect-kvk-api-key')).toHaveValue(
			'***configured***',
		)
		await expect(page.locator('#exclude-inactive')).not.toBeChecked()
		await expect(page.locator('#oc-enabled')).toBeChecked()
		expect(await chosen(page, 'Provinces')).toEqual(['Utrecht', 'Gelderland'])
		expect(await chosen(page, 'Legal Forms')).toEqual(['BV'])
	})

	test('saving sends the lists as arrays, leaves the masked key out and says it saved', async ({
		page,
	}) => {
		const puts = await serveSettings(page, SAVED)
		await page.goto(MARKETING)
		await expect(page.locator('#prospect-sbi-codes')).toHaveValue('62, 72', {
			timeout: 30000,
		})

		await page.locator('#prospect-sbi-codes').fill(' 62 , 6201,, 72 ')
		await page.locator('#prospect-keywords').fill('horeca, retail ,')
		await page.getByRole('button', { name: 'Save ICP Settings' }).click()

		await expect(page.getByText('ICP settings saved successfully')).toBeVisible({
			timeout: 15000,
		})
		expect(puts).toHaveLength(1)
		expect(puts[0].sbiCodes).toEqual(['62', '6201', '72'])
		expect(puts[0].keywords).toEqual(['horeca', 'retail'])
		expect(puts[0]).not.toHaveProperty('kvkApiKey')
		expect(puts[0].employeeCountMin).toBe(10)
		expect(puts[0].provinces).toEqual(['Utrecht', 'Gelderland'])

		// A new key typed over the mask is sent.
		await page.locator('#prospect-kvk-api-key').fill('l7xx-new-key')
		await page.getByRole('button', { name: 'Save ICP Settings' }).click()
		await expect.poll(() => puts.length).toBe(2)
		expect(puts[1].kvkApiKey).toBe('l7xx-new-key')
	})
})
