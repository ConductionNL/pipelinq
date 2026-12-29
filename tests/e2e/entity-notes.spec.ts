/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Notes on a lead's Notes tab: add, list newest first, delete your own, and
 * the Add note button staying disabled until there is something to save.
 *
 * The lead is seeded through OpenRegister's object API with a run tag in its
 * title and removed afterwards; notes are made and removed through the UI.
 *
 * @spec openspec/specs/entity-notes/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2e${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let admin: APIRequestContext
let leadId = ''

/**
 * Open the lead page on its Notes tab.
 *
 * @param page The page.
 * @return The notes card.
 */
async function openNotes(page: Page): Promise<Locator> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await openNotesTab(page)
	const card = page.locator('.cn-notes-card').first()
	await expect(card.getByTestId('cn-note-composer')).toBeVisible({
		timeout: 30000,
	})
	return card
}

/**
 * Type a note and press Add note.
 *
 * @param card The notes card.
 * @param text The note.
 */
async function addNote(card: Locator, text: string): Promise<void> {
	await card.getByRole('textbox', { name: 'Note' }).fill(text)
	await card.getByRole('button', { name: 'Add note' }).click()
	await expect(
		card.getByTestId('cn-note-body').filter({ hasText: text }),
	).toHaveCount(1, { timeout: 30000 })
}

test.describe('Entity notes', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const pipelines = await (
			await admin.get(`${OR}/pipeline`, { params: { _limit: '1' } })
		).json()
		const pipeline = pipelines.results?.[0]
		expect(pipeline, 'the instance needs a pipeline').toBeTruthy()
		const created = await admin.post(`${OR}/lead`, {
			data: {
				title: `E2E-NOTES-${RUN} lead`,
				pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			},
		})
		expect(created.ok(), `creating a lead: ${created.status()}`).toBeTruthy()
		const lead = await created.json()
		leadId = String(lead.id ?? lead['@self']?.id ?? lead.uuid)
	})

	test.afterAll(async () => {
		if (leadId !== '') {
			await admin.delete(`${OR}/lead/${leadId}`)
		}
		await admin.dispose()
	})

	// @e2e openspec/specs/entity-notes/spec.md#submit-button-disabled-for-empty-messages
	test('Add note stays disabled for an empty or blank message and enables once there is text', async ({
		page,
	}) => {
		const card = await openNotes(page)
		const add = card.getByRole('button', { name: 'Add note' })
		const input = card.getByRole('textbox', { name: 'Note' })

		await expect(add).toBeDisabled()
		await input.fill('   ')
		await expect(add).toBeDisabled()
		await input.fill(`Typed ${RUN}`)
		await expect(add).toBeEnabled()
		await input.fill('')
		await expect(add).toBeDisabled()
	})

	// @e2e openspec/specs/entity-notes/spec.md#add-a-note-to-an-entity
	test('a note typed on the lead shows at the top under the author, and the input is cleared', async ({
		page,
	}) => {
		const card = await openNotes(page)
		const text = `First note ${RUN}`
		await addNote(card, text)

		const note = card.locator('.cn-notes-card__thread').filter({ hasText: text })
		await expect(note.locator('.cn-notes-card__author')).toHaveText('admin')
		await expect(note.locator('.cn-notes-card__time')).not.toHaveText('')
		await expect(card.getByRole('textbox', { name: 'Note' })).toHaveText('')
		await expect(card.getByRole('button', { name: 'Add note' })).toBeDisabled()
	})

	// @e2e openspec/specs/entity-notes/spec.md#view-notes-on-an-entity
	test('notes added earlier are listed newest first with their author', async ({
		page,
	}) => {
		const card = await openNotes(page)
		const second = `Second note ${RUN}`
		await addNote(card, second)

		// The first test's note is still on the lead: it comes below the new one.
		const bodies = card.getByTestId('cn-note-body')
		await expect(bodies).toHaveCount(2)
		await expect(bodies.nth(0)).toContainText(second)
		await expect(bodies.nth(1)).toContainText(`First note ${RUN}`)
		await expect(card.locator('.cn-notes-card__author')).toHaveText([
			'admin',
			'admin',
		])

		// And they are still there after a reload of the page.
		await page.reload()
		const again = await openNotesAfterReload(page)
		await expect(again.getByTestId('cn-note-body').nth(0)).toContainText(second)
	})

	// @e2e openspec/specs/entity-notes/spec.md#delete-own-note
	test('deleting your own note removes it from the list without a reload', async ({
		page,
	}) => {
		const card = await openNotes(page)
		const second = `Second note ${RUN}`
		const note = card
			.locator('.cn-notes-card__thread')
			.filter({ hasText: second })
		await expect(note).toHaveCount(1)
		await note.getByRole('button', { name: 'Delete note' }).click()
		// A confirmation may stand in front of the delete.
		const confirm = page
			.getByRole('dialog')
			.getByRole('button', { name: /^(Delete|Yes|Confirm|OK)/ })
		if (
			await confirm
				.first()
				.isVisible({ timeout: 2000 })
				.catch(() => false)
		) {
			await confirm.first().click()
		}
		await expect(
			card.locator('.cn-notes-card__thread').filter({ hasText: second }),
		).toHaveCount(0, { timeout: 30000 })
		await expect(
			card
				.getByTestId('cn-note-body')
				.filter({ hasText: `First note ${RUN}` }),
		).toHaveCount(1)

		// It is gone on the server too, not only from the list on screen.
		await page.reload()
		const again = await openNotesAfterReload(page)
		await expect(
			again
				.getByTestId('cn-note-body')
				.filter({ hasText: `First note ${RUN}` }),
		).toHaveCount(1, { timeout: 30000 })
		await expect(
			again.getByTestId('cn-note-body').filter({ hasText: second }),
		).toHaveCount(0)
	})
})

/**
 * Click the Notes tab: in the tab strip, or under its More menu when the strip
 * is full. The strip re-lays itself out while it loads, so the click is retried
 * until the Notes card shows.
 *
 * @param page The page.
 */
async function openNotesTab(page: Page): Promise<void> {
	await expect(async () => {
		if (await page.locator('.cn-notes-card').first().isVisible()) {
			return
		}
		const notesTab = page.getByRole('tab', { name: 'Notes', exact: true })
		if (!(await notesTab.isVisible())) {
			await page
				.getByRole('tablist')
				.getByText('More', { exact: true })
				.click({ timeout: 5000 })
		}
		await page
			.getByRole('tab', { name: 'Notes', exact: true })
			.or(page.getByRole('menuitem', { name: 'Notes', exact: true }))
			.or(page.getByRole('menuitemradio', { name: 'Notes', exact: true }))
			.first()
			.click({ timeout: 5000 })
		await expect(page.locator('.cn-notes-card').first()).toBeVisible({
			timeout: 5000,
		})
	}).toPass({ timeout: 60000 })
}

/**
 * The notes card again after a reload, on whichever tab the page opens.
 *
 * @param page The page.
 * @return The notes card.
 */
async function openNotesAfterReload(page: Page): Promise<Locator> {
	await expect(page.locator('#content-vue')).toBeVisible({ timeout: 30000 })
	await openNotesTab(page)
	const card = page.locator('.cn-notes-card').first()
	await expect(card.getByTestId('cn-note-composer')).toBeVisible({
		timeout: 30000,
	})
	return card
}
