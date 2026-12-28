/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Notes on a lead (Notes tab): the empty state, the disabled Add note button, adding a trimmed
 * note that shows its author and time and clears the box, newest first, and deleting an own note.
 *
 * @e2e entity-notes::empty-notes-state
 * @e2e entity-notes::submit-button-disabled-for-empty-messages
 * @e2e entity-notes::add-a-note-to-an-entity
 * @e2e entity-notes::view-notes-on-an-entity
 * @e2e entity-notes::delete-own-note
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let admin: APIRequestContext
let leadId = ''

/** Open the Notes tab of the lead (it sits under More when the strip is full). */
async function openNotes(page: Page): Promise<void> {
	await gotoAppRoute(page, `/leads/${leadId}`)
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
	await page.getByRole('tablist').getByText('More', { exact: true }).click()
	await page
		.getByTestId('cn-tabs-fit-more-item')
		.filter({ hasText: 'Notes' })
		.dispatchEvent('click')
	await expect(page.getByTestId('cn-note-composer')).toBeVisible({
		timeout: 30000,
	})
}

async function addNote(page: Page, text: string): Promise<void> {
	const box = page
		.getByTestId('cn-note-composer')
		.locator('[contenteditable]')
		.first()
	await box.click()
	await page.keyboard.type(text)
	await page.getByRole('button', { name: 'Add note' }).click()
}

test.describe('Entity notes on a lead', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async () => {
		admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const pipelines = await (
			await admin.get(`${OR}/pipeline`, { params: { _limit: '1' } })
		).json()
		const pipeline = pipelines.results?.[0]
		expect(pipeline, 'a pipeline to put the lead in').toBeTruthy()
		const created = await admin.post(`${OR}/lead`, {
			data: {
				title: `E2E-EN-${RUN} lead`,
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

	// @e2e openspec/specs/entity-notes/spec.md#empty-notes-state
	test('a lead without notes says so, and the Add note button stays disabled until there is text', async ({
		page,
	}) => {
		await openNotes(page)
		await expect(page.getByText('No notes yet')).toBeVisible()
		await expect(page.getByTestId('cn-note-body')).toHaveCount(0)
		const add = page.getByRole('button', { name: 'Add note' })
		await expect(add).toBeDisabled()

		// The box is still there for the first note; whitespace alone does not enable the button.
		const box = page
			.getByTestId('cn-note-composer')
			.locator('[contenteditable]')
			.first()
		await box.click()
		await page.keyboard.type('   ')
		await expect(add).toBeDisabled()
		await page.keyboard.type('first words')
		await expect(add).toBeEnabled()
	})

	test('adding a note shows it with its author, clears the box and drops the empty state', async ({
		page,
	}) => {
		await openNotes(page)
		await addNote(page, `   Eerste notitie ${RUN}   `)

		const body = page
			.getByTestId('cn-note-body')
			.filter({ hasText: `Eerste notitie ${RUN}` })
		await expect(body).toHaveCount(1, { timeout: 15000 })
		await expect(body).toHaveText(`Eerste notitie ${RUN}`)
		const note = page.locator('.cn-notes-card__note').filter({ has: body })
		await expect(note.locator('.cn-notes-card__author')).toHaveText('admin')
		await expect(note.locator('.cn-notes-card__time')).not.toHaveText('')
		await expect(page.getByText('No notes yet')).toHaveCount(0)
		// The box is empty again, so the button is disabled again.
		await expect(page.getByRole('button', { name: 'Add note' })).toBeDisabled()
	})

	test('notes list newest first and survive a reload', async ({ page }) => {
		await openNotes(page)
		await addNote(page, `Tweede notitie ${RUN}`)
		const bodies = page.getByTestId('cn-note-body')
		await expect(bodies).toHaveCount(2, { timeout: 15000 })
		await expect(bodies.nth(0)).toHaveText(`Tweede notitie ${RUN}`)
		await expect(bodies.nth(1)).toHaveText(`Eerste notitie ${RUN}`)

		await openNotes(page)
		await expect(page.getByTestId('cn-note-body')).toHaveCount(2, {
			timeout: 15000,
		})
		await expect(page.getByTestId('cn-note-body').nth(0)).toHaveText(
			`Tweede notitie ${RUN}`,
		)
	})

	test('deleting an own note removes it from the list without a reload', async ({
		page,
	}) => {
		await openNotes(page)
		const second = page
			.getByTestId('cn-note-body')
			.filter({ hasText: `Tweede notitie ${RUN}` })
		await expect(second).toHaveCount(1, { timeout: 15000 })
		await page
			.locator('.cn-notes-card__note')
			.filter({ has: second })
			.getByRole('button', { name: 'Delete note' })
			.click()

		await expect(second).toHaveCount(0, { timeout: 15000 })
		await expect(page.getByTestId('cn-note-body')).toHaveCount(1)
		await expect(page.getByTestId('cn-note-body')).toHaveText(
			`Eerste notitie ${RUN}`,
		)

		// Gone for good, not only hidden.
		await openNotes(page)
		await expect(page.getByTestId('cn-note-body')).toHaveCount(1, {
			timeout: 15000,
		})
	})
})
