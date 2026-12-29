/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Quotes section on the admin page's General tab (board PqAdmin,
 * Offertes): the number the next quote gets is shown under the number format
 * and follows the format as the admin types it, and a format without the
 * year or a PDF folder outside Files is named under the field and not saved.
 *
 *   @e2e product-catalog-quoting::the-next-number-is-previewed
 *   @e2e product-catalog-quoting::a-format-without-the-year-is-refused
 *   @e2e product-catalog-quoting::a-folder-outside-files-is-refused
 *
 * The counter is set to 141 for this year through the provisioning API so the
 * preview has a known number; every app value the run touches is put back.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-setting-that-would-break-quotes-is-refused-req-qset-002
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE_URL = resolveBaseUrl()
const ADMIN_PAGE = '/index.php/settings/admin/pipelinq#general'
const CONFIG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = {
	'OCS-APIRequest': 'true',
	Accept: 'application/json',
	Authorization: `Basic ${Buffer.from(`${ADMIN.username}:${ADMIN.password}`).toString('base64')}`,
}
const KEYS = [
	'quote_number_counter',
	'quote_number_counter_year',
	'quote_number_format',
	'quote_pdf_folder',
] as const
const YEAR = new Date().getFullYear()

let api: APIRequestContext
const previous: Record<string, string | null> = {}

/**
 * Read one pipelinq app value.
 *
 * @param key The key.
 * @return The value, or null when none is stored.
 */
async function readValue(key: string): Promise<string | null> {
	const response = await api.get(`${CONFIG}/${key}?format=json`, {
		headers: HEADERS,
	})
	if (!response.ok()) {
		return null
	}
	const value = (await response.json())?.ocs?.data?.data
	return typeof value === 'string' && value !== '' ? value : null
}

/**
 * Write one pipelinq app value, or delete it for null.
 *
 * @param key The key.
 * @param value The value.
 */
async function writeValue(key: string, value: string | null): Promise<void> {
	const response =
		value === null
			? await api.delete(`${CONFIG}/${key}`, { headers: HEADERS })
			: await api.post(`${CONFIG}/${key}`, {
					headers: HEADERS,
					form: { value },
				})
	expect(response.ok(), `${key} could be written`).toBe(true)
}

/**
 * Open the admin page on General and return the Quotes section.
 *
 * @param page The page.
 * @return The section.
 */
async function openQuotes(page: Page) {
	await page.goto(ADMIN_PAGE)
	// NcTextField hands data-testid to its <input>.
	const formatInput = page.getByTestId('quote-settings-format')
	await expect(formatInput).toBeVisible({ timeout: 60000 })
	await formatInput.scrollIntoViewIfNeeded()
	return {
		formatInput,
		folderInput: page.getByTestId('quote-settings-folder'),
		save: page.getByTestId('quote-settings-save'),
		section: page.locator('.quote-settings'),
	}
}

test.describe('the Quotes section of the admin page', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			ignoreHTTPSErrors: true,
		})
		for (const key of KEYS) {
			previous[key] = await readValue(key)
		}
		await writeValue('quote_number_format', null)
		await writeValue('quote_pdf_folder', null)
		await writeValue('quote_number_counter_year', String(YEAR))
		await writeValue('quote_number_counter', '141')
	})

	test.afterAll(async () => {
		for (const key of KEYS) {
			await writeValue(key, previous[key] ?? null)
		}
		await api.dispose()
	})

	test('the next number is shown under the format and follows what the admin types', async ({
		page,
	}) => {
		const quotes = await openQuotes(page)
		await expect(quotes.formatInput).toHaveValue('OFF-{jaar}-{volgnummer:4}')
		await expect(
			quotes.section.getByText(`Next: OFF-${YEAR}-0142`),
		).toBeVisible()

		await quotes.formatInput.fill('Q-{jaar}-{volgnummer:6}')
		await expect(
			quotes.section.getByText(`Next: Q-${YEAR}-000142`),
		).toBeVisible()
		await expect(quotes.section.getByText(`Next: OFF-${YEAR}-0142`)).toHaveCount(
			0,
		)
	})

	test('a format without the year is named under the field and not saved', async ({
		page,
	}) => {
		const quotes = await openQuotes(page)
		await quotes.formatInput.fill('OFF-{volgnummer}')

		await expect(
			quotes.section.getByText(
				'The number format holds {jaar} and {volgnummer} once each',
			),
		).toBeVisible()
		await expect(quotes.section.getByText(/^Next: /)).toHaveCount(0)
		await expect(quotes.save).toBeDisabled()

		// The server holds the same rule when the value reaches it, and stores nothing.
		const refused = await api.post('/index.php/apps/pipelinq/api/settings', {
			headers: { ...HEADERS, 'Content-Type': 'application/json' },
			data: { quote_number_format: 'OFF-{volgnummer}' },
		})
		expect(refused.status()).toBe(400)
		expect(await refused.text()).toContain('{jaar}')
		expect(await readValue('quote_number_format')).toBeNull()

		await page.reload()
		await expect(page.getByTestId('quote-settings-format')).toHaveValue(
			'OFF-{jaar}-{volgnummer:4}',
			{ timeout: 60000 },
		)
	})

	test('a folder outside Files is named under the field and not saved', async ({
		page,
	}) => {
		const quotes = await openQuotes(page)
		await quotes.folderInput.fill('Pipelinq/../elders')

		await expect(
			quotes.section.getByText(
				'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}',
			),
		).toBeVisible()
		await expect(quotes.save).toBeDisabled()

		// A folder in Files is accepted again, and the problem goes.
		await quotes.folderInput.fill('/Pipelinq/Offertes/{jaar}')
		await expect(
			quotes.section.getByText(
				'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}',
			),
		).toHaveCount(0)
		await expect(quotes.save).toBeEnabled()
		expect(await readValue('quote_pdf_folder')).toBeNull()
	})
})
