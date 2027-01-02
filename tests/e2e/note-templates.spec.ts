/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Notitiesjablonen on the Algemeen tab (change note-templates-admin, board
 * PqAdmin): an admin adds a note template, and a lead's note box offers it
 * under "Start from a template" beside the lead and the generic templates,
 * not the client ones; picking it fills the empty note.
 *
 * @e2e entity-notes::note-templates-enterprise
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import {
	dismissSupportDialog,
	dismissWalkthrough,
	gotoAppRoute,
} from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const ADMIN_PAGE = '/index.php/settings/admin/pipelinq'
const SETTINGS = '/index.php/apps/pipelinq/api/settings'
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const NAME = `E2E notitie ${RUN}`
const BODY = `Gesproken met [naam] over ${RUN}.`

let admin: APIRequestContext
let previous = ''
let leadId = ''

test.describe('Note templates', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async () => {
		admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		const read = await admin.get(SETTINGS)
		expect(read.ok(), 'reading the settings').toBeTruthy()
		const body = await read.json()
		previous = String((body.config ?? body).note_templates ?? '')
		// Start from the shipped templates.
		expect(
			(await admin.post(SETTINGS, { data: { note_templates: '' } })).ok(),
		).toBeTruthy()
	})

	test.afterAll(async () => {
		await admin.post(SETTINGS, { data: { note_templates: previous } })
		if (leadId !== '') {
			await admin.delete(`${OR}/lead/${leadId}`)
		}
		await admin.dispose()
	})

	test('an admin adds a note template on Algemeen', async ({ page }) => {
		await page.goto(`${ADMIN_PAGE}#general`)
		const section = page.locator('.note-templates')
		await expect(section).toBeVisible({ timeout: 30000 })
		await expect(
			section
				.getByTestId('note-templates-row')
				.filter({ hasText: 'Kwalificatiegesprek' }),
		).toContainText('Lead')
		await expect(
			section
				.getByTestId('note-templates-row')
				.filter({ hasText: 'Klachtafhandeling' }),
		).toContainText('Client')

		await section.getByTestId('note-templates-add').click()
		const form = section.getByTestId('note-templates-form')
		await form.getByLabel('Name').fill(NAME)
		await form.getByLabel('Text').fill(BODY)
		await form.getByRole('button', { name: 'Save' }).click()

		await expect(
			section.getByTestId('note-templates-row').filter({ hasText: NAME }),
		).toContainText('All')
		await expect(form).toHaveCount(0)

		const stored = JSON.parse(
			String(
				((await (await admin.get(SETTINGS)).json()).config ?? {})
					.note_templates,
			),
		)
		expect(
			stored.find((template: { name: string }) => template.name === NAME),
		).toMatchObject({ for: 'all', kind: 'note', body: BODY })
	})

	test("a lead's note box offers it and fills the note with its text", async ({
		page,
	}) => {
		const answer = await (
			await admin.get('/index.php/apps/pipelinq/api/note-templates?for=lead')
		).json()
		const names = answer.results.map(
			(template: { name: string }) => template.name,
		)
		expect(names).toEqual(
			expect.arrayContaining([NAME, 'Kwalificatiegesprek', 'Eerste contact']),
		)
		expect(names).not.toContain('Klachtafhandeling')

		const pipelines = await (
			await admin.get(`${OR}/pipeline`, { params: { _limit: '1' } })
		).json()
		const pipeline = pipelines.results?.[0]
		test.skip(!pipeline, 'no pipeline on this instance')
		const created = await admin.post(`${OR}/lead`, {
			data: {
				title: `E2E-NT-${RUN} lead`,
				pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			},
		})
		expect(created.ok(), `creating a lead: ${created.status()}`).toBeTruthy()
		const lead = await created.json()
		leadId = String(lead.id ?? lead['@self']?.id ?? lead.uuid)

		await gotoAppRoute(page, `/leads/${leadId}`)
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		// Notes sits in the tab strip, or under its More menu when the strip is full.
		const notesTab = page.getByRole('tab', { name: 'Notes', exact: true })
		if (!(await notesTab.isVisible().catch(() => false))) {
			await page
				.getByRole('tablist')
				.getByText('More', { exact: true })
				.click()
		}
		await page
			.getByRole('tab', { name: 'Notes', exact: true })
			.or(page.getByRole('menuitem', { name: 'Notes', exact: true }))
			.or(page.getByRole('menuitemradio', { name: 'Notes', exact: true }))
			.first()
			.click()

		const picker = page.getByTestId('cn-note-composer-template')
		await expect(picker).toBeVisible({ timeout: 30000 })
		await picker.locator('input').click()
		const options = page.locator('.vs__dropdown-menu [role="option"]')
		await expect(options.filter({ hasText: NAME })).toHaveCount(1, {
			timeout: 15000,
		})
		await expect(options.filter({ hasText: 'Kwalificatiegesprek' })).toHaveCount(
			1,
		)
		await expect(options.filter({ hasText: 'Klachtafhandeling' })).toHaveCount(0)
		await options.filter({ hasText: NAME }).click()

		await expect(
			page
				.getByTestId('cn-note-composer')
				.locator('[contenteditable]')
				.first(),
		).toContainText(`Gesproken met [naam] over ${RUN}.`)
	})
})
