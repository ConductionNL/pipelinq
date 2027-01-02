/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lead Sources and Request Channels on the General tab of the admin page:
 * the defaults the repair step creates, the section with its add button and
 * removable chips, adding, renaming by double-click, and removing after the
 * usage check. Adding, renaming and removing go to the real settings-tags
 * API; only the usage count (an OpenRegister search) is served by the test,
 * so the count in the confirm dialog is known.
 *
 * @e2e admin-settings::default-lead-sources
 * @e2e admin-settings::list-lead-sources
 * @e2e admin-settings::add-a-custom-source
 * @e2e admin-settings::rename-a-source-via-double-click
 * @e2e admin-settings::remove-a-source-with-usage-check
 * @e2e admin-settings::default-request-channels
 * @e2e admin-settings::list-request-channels
 * @e2e admin-settings::add-a-custom-channel
 * @e2e admin-settings::remove-a-channel-with-usage-check
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

const GENERAL = '/index.php/settings/admin/pipelinq#general'
const SEARCH = /\/apps\/openregister\/api\/objects\//

/**
 * Open the General tab and return the named settings section.
 *
 * @param page The page.
 * @param title The section title.
 * @return The section.
 */
async function openSection(page: Page, title: string): Promise<Locator> {
	await page.goto(GENERAL)
	const section = page
		.locator('[data-testid="cn-settings-section"]')
		.filter({
			has: page.locator('h2', { hasText: new RegExp(`^\\s*${title}\\s*$`) }),
		})
		.first()
	await expect(section.locator('.tag-chip').first()).toBeVisible({
		timeout: 30000,
	})
	return section
}

/**
 * The chip labels of a section.
 *
 * @param section The section.
 * @return The labels.
 */
async function chips(section: Locator): Promise<string[]> {
	return (await section.locator('.tag-chip__label').allTextContents()).map((s) =>
		s.trim(),
	)
}

/**
 * Answer the usage search for one value with a count, and record its URL.
 *
 * @param page The page.
 * @param field The field searched on.
 * @param value The value searched for.
 * @param total The count to answer.
 * @return The matching search URLs.
 */
async function serveUsage(
	page: Page,
	field: string,
	value: string,
	total: number,
): Promise<string[]> {
	const urls: string[] = []
	await page.route(SEARCH, async (route) => {
		const url = new URL(route.request().url())
		if (url.searchParams.get(field) !== value) {
			await route.continue()
			return
		}
		urls.push(route.request().url())
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results: [], total }),
		})
	})
	return urls
}

/**
 * Click a chip's remove button, accept the confirm dialog, and return its text.
 *
 * @param page The page.
 * @param section The section.
 * @param label The chip label.
 * @return The dialog's message.
 */
async function removeChip(
	page: Page,
	section: Locator,
	label: string,
): Promise<string> {
	const dialog = page.waitForEvent('dialog')
	await section
		.locator('.tag-chip')
		.filter({ hasText: label })
		.getByRole('button', { name: 'Remove' })
		.click()
	const shown = await dialog
	const message = shown.message()
	await shown.accept()
	return message
}

test.describe('admin Lead Sources', () => {
	test.describe.configure({ mode: 'serial' })

	const stamp = Date.now().toString(36)
	const added = `Trade Show ${stamp}`
	const renamed = `Beurs ${stamp}`

	test('the defaults are there: Website, Email, Phone, Referral, Partner, Campaign, Social media, Event, Other', async ({
		page,
	}) => {
		const section = await openSection(page, 'Lead Sources')
		const labels = await chips(section)
		for (const label of [
			'Website',
			'Email',
			'Phone',
			'Referral',
			'Partner',
			'Campaign',
			'Social media',
			'Event or fair',
			'Other',
		]) {
			expect(labels).toContain(label)
		}
	})

	test('the section is titled Lead Sources, offers Add source and a remove button on every chip', async ({
		page,
	}) => {
		const section = await openSection(page, 'Lead Sources')
		await expect(
			section.getByRole('button', { name: 'Add source' }),
		).toBeVisible()
		const count = await section.locator('.tag-chip').count()
		expect(count).toBeGreaterThan(0)
		await expect(section.locator('.tag-chip .tag-chip__remove')).toHaveCount(
			count,
		)
	})

	test('Add source, a name and Enter adds the source, and it stays after a reload', async ({
		page,
	}) => {
		let section = await openSection(page, 'Lead Sources')
		await section.getByRole('button', { name: 'Add source' }).click()
		const input = section.getByRole('textbox', { name: 'Enter source name…' })
		await expect(input).toBeFocused()
		await input.fill(added)
		await input.press('Enter')

		await expect(
			section.locator('.tag-chip__label', { hasText: added }),
		).toBeVisible({ timeout: 15000 })
		await expect(input).toHaveCount(0)

		section = await openSection(page, 'Lead Sources')
		expect(await chips(section)).toContain(added)
	})

	test('double-clicking a source edits it in place: Escape cancels, Enter renames', async ({
		page,
	}) => {
		let section = await openSection(page, 'Lead Sources')
		await section.locator('.tag-chip__label', { hasText: added }).dblclick()
		const edit = section.getByRole('textbox', { name: `Rename tag ${added}` })
		await expect(edit).toHaveValue(added)
		await edit.fill('Not kept')
		await edit.press('Escape')
		await expect(edit).toHaveCount(0)
		expect(await chips(section)).toContain(added)
		expect(await chips(section)).not.toContain('Not kept')

		await section.locator('.tag-chip__label', { hasText: added }).dblclick()
		await expect(edit).toHaveValue(added)
		await edit.fill(renamed)
		await edit.press('Enter')
		await expect(
			section.locator('.tag-chip__label', { hasText: renamed }),
		).toBeVisible({ timeout: 15000 })

		section = await openSection(page, 'Lead Sources')
		const labels = await chips(section)
		expect(labels).toContain(renamed)
		expect(labels).not.toContain(added)
	})

	test('removing a source in use names how many leads use it, then removes it', async ({
		page,
	}) => {
		const urls = await serveUsage(page, 'source', renamed, 3)
		let section = await openSection(page, 'Lead Sources')

		const message = await removeChip(page, section, renamed)

		expect(urls).toHaveLength(1)
		expect(message).toBe(
			`3 items currently use "${renamed}". They will retain their value, but it will no longer be available for new items.`,
		)
		await expect(
			section.locator('.tag-chip__label', { hasText: renamed }),
		).toHaveCount(0, { timeout: 15000 })
		section = await openSection(page, 'Lead Sources')
		expect(await chips(section)).not.toContain(renamed)
	})
})

test.describe('admin Request Channels', () => {
	test.describe.configure({ mode: 'serial' })

	const added = `Service Desk ${Date.now().toString(36)}`

	test('the defaults are there: Phone, Email, Website, Front desk, Letter', async ({
		page,
	}) => {
		const section = await openSection(page, 'Request Channels')
		const labels = await chips(section)
		for (const label of ['Phone', 'Email', 'Website', 'Front desk', 'Letter']) {
			expect(labels).toContain(label)
		}
	})

	test('the section is titled Request Channels and offers Add channel', async ({
		page,
	}) => {
		const section = await openSection(page, 'Request Channels')
		await expect(
			section.getByRole('button', { name: 'Add channel' }),
		).toBeVisible()
		await expect(section.locator('.tag-chip .tag-chip__remove')).toHaveCount(
			await section.locator('.tag-chip').count(),
		)
	})

	test('Add channel, a name and Enter adds the channel, and it stays after a reload', async ({
		page,
	}) => {
		let section = await openSection(page, 'Request Channels')
		await section.getByRole('button', { name: 'Add channel' }).click()
		const input = section.getByRole('textbox', { name: 'Enter channel name…' })
		await input.fill(added)
		await input.press('Enter')
		await expect(
			section.locator('.tag-chip__label', { hasText: added }),
		).toBeVisible({ timeout: 15000 })

		section = await openSection(page, 'Request Channels')
		expect(await chips(section)).toContain(added)
	})

	test('removing a channel in use counts the requests using it first, then removes it', async ({
		page,
	}) => {
		const urls = await serveUsage(page, 'channel', added, 1)
		const section = await openSection(page, 'Request Channels')

		const message = await removeChip(page, section, added)

		expect(urls).toHaveLength(1)
		expect(new URL(urls[0]).searchParams.get('ticketType')).toBe('request')
		expect(message).toBe(
			`1 item currently uses "${added}". It will retain its value, but it will no longer be available for new items.`,
		)
		await expect(
			section.locator('.tag-chip__label', { hasText: added }),
		).toHaveCount(0, { timeout: 15000 })
	})
})
