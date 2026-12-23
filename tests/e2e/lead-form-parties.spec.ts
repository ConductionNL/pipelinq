/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The New lead form's linked parties, and the Signals card on the lead page:
 * the client field lists clients before anything is typed, offers to create
 * a client nobody has (seeded with the typed name, selected on save, the old
 * selection kept on cancel), and scopes the contact field to the chosen
 * client. The form has no probability field. A lead without signal lines
 * shows no Signals card; one with lines shows them.
 *
 * Clients, contacts and leads are seeded through OpenRegister's object API
 * with a run tag in every name, and removed afterwards.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = `e2elp${Date.now().toString(36)}`
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let pipelineId = ''
let firstStage = ''
const made: Array<{ schema: string; id: string }> = []
const clients: Record<string, string> = {}
const contacts: Record<string, string> = {}

/**
 * Create one object and remember it for removal.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`seeding a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * Open the New lead dialog from the leads list.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openNewLead(page: Page): Promise<Locator> {
	await gotoAppRoute(page, '/leads')
	await page.getByTestId('cn-index-header-button-add').click()
	const dialog = page
		.getByRole('dialog')
		.filter({ has: page.getByTestId('lead-create-save') })
	await expect(dialog).toBeVisible({ timeout: 20_000 })
	return dialog
}

/**
 * The text input of one of the form's party pickers.
 *
 * @param dialog The New lead dialog.
 * @param field client or contact.
 * @return The input.
 */
function partyInput(dialog: Locator, field: 'client' | 'contact'): Locator {
	return dialog.getByTestId(`lead-form-${field}`).locator('input')
}

/**
 * Type into a party picker and choose the option with that text.
 *
 * @param page The page.
 * @param dialog The New lead dialog.
 * @param field client or contact.
 * @param name The option to choose.
 */
async function choose(
	page: Page,
	dialog: Locator,
	field: 'client' | 'contact',
	name: string,
): Promise<void> {
	const input = partyInput(dialog, field)
	await input.click()
	await input.fill(name)
	const option = page.getByRole('option', { name, exact: true })
	await expect(option).toBeVisible({ timeout: 15_000 })
	await option.click()
	// The picker shows "Loading..." while it resolves the chosen object's label.
	await expect(dialog.getByTestId(`lead-form-${field}`)).toContainText(name, {
		timeout: 20_000,
	})
}

test.describe('lead form parties and signals', () => {
	test.describe.configure({ timeout: 90_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const response = await api.get(`${OR}/pipeline`, {
			params: { _limit: '50' },
		})
		expect(
			response.ok(),
			`reading the pipelines: ${response.status()}`,
		).toBeTruthy()
		const pipelines = (await response.json()).results ?? []
		const pipeline = pipelines.find(
			(p: { stages?: unknown[] }) => (p.stages ?? []).length > 0,
		)
		expect(pipeline, 'the instance has a pipeline with stages').toBeTruthy()
		pipelineId = String(pipeline.id)
		firstStage = String(pipeline.stages[0].name ?? pipeline.stages[0].title)

		for (const key of ['Utrecht', 'Delft']) {
			clients[key] = await seed('client', {
				name: `${RUN} ${key}`,
				type: 'organization',
				contactsUid: `${RUN}-${key}`,
			})
		}
		contacts.Petra = await seed('contact', {
			name: `${RUN} Petra`,
			email: 'petra@utrecht.example',
			role: 'Sales manager',
			client: clients.Utrecht,
			contactsUid: `${RUN}-petra`,
		})
		contacts.Daan = await seed('contact', {
			name: `${RUN} Daan`,
			email: 'daan@delft.example',
			role: 'Inkoop',
			client: clients.Delft,
			contactsUid: `${RUN}-daan`,
		})
	})

	test.afterAll(async () => {
		// Removing a dozen objects outlasts the default 30 s hook budget on PostgreSQL.
		test.setTimeout(180_000)
		// Leads first, then contacts, then the clients they point at.
		const order = ['lead', 'contact', 'client']
		for (const schema of order) {
			for (const item of made.filter((m) => m.schema === schema)) {
				await api.delete(`${OR}/${schema}/${item.id}`)
			}
		}
		// A client made through the form is found by its run-tagged name.
		const response = await api.get(`${OR}/client`, {
			params: { _search: RUN, _limit: '20' },
		})
		if (response.ok()) {
			for (const client of (await response.json()).results ?? []) {
				if (String(client.name ?? '').startsWith(RUN)) {
					await api.delete(
						`${OR}/client/${client.id ?? client['@self']?.id}`,
					)
				}
			}
		}
		await api.dispose()
	})

	/*
	 * @e2e lead-management::1-browse-clients-without-typing
	 */
	test('the client field lists clients before anything is typed', async ({
		page,
	}) => {
		const dialog = await openNewLead(page)
		const input = partyInput(dialog, 'client')
		await expect(input).toHaveValue('')
		await input.click()
		await expect(page.getByRole('option').first()).toBeVisible({
			timeout: 15_000,
		})
		expect(await page.getByRole('option').count()).toBeGreaterThan(1)
		await expect(input).toHaveValue('')
		// What is listed are clients, not a create offer for an empty term.
		await expect(page.getByRole('option', { name: /^Create "/ })).toHaveCount(0)
	})

	/*
	 * @e2e lead-management::2-create-a-client-the-system-does-not-have
	 */
	test('a client name nobody has offers a create that opens the client form, selects the new client, and cancel keeps the old one', async ({
		page,
	}) => {
		const dialog = await openNewLead(page)
		await choose(page, dialog, 'client', `${RUN} Utrecht`)

		// Cancel: the previous selection stays.
		const cancelled = `${RUN} Cancelled bv`
		await partyInput(dialog, 'client').fill(cancelled)
		await page.getByRole('option', { name: `Create "${cancelled}"` }).click()
		let clientForm = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('client-form-save') })
		await expect(clientForm).toBeVisible({ timeout: 15_000 })
		await expect(clientForm.getByTestId('client-name-input')).toHaveValue(
			cancelled,
		)
		await clientForm.getByTestId('client-create-cancel').click()
		await expect(clientForm).toHaveCount(0)
		await expect(dialog.getByTestId('lead-form-client')).toContainText(
			`${RUN} Utrecht`,
		)

		// Save: the new client exists and is the lead form's client.
		const created = `${RUN} Nieuw bedrijf`
		await partyInput(dialog, 'client').fill(created)
		await page.getByRole('option', { name: `Create "${created}"` }).click()
		clientForm = page
			.getByRole('dialog')
			.filter({ has: page.getByTestId('client-form-save') })
		await expect(clientForm.getByTestId('client-name-input')).toHaveValue(
			created,
		)
		// The type is the one field the client form still needs; Save stays off until it is set.
		await clientForm.getByText('Organisation', { exact: true }).click()
		await clientForm.getByTestId('client-form-save').click()
		await expect(clientForm).toHaveCount(0, { timeout: 20_000 })
		await expect(dialog.getByTestId('lead-form-client')).toContainText(created, {
			timeout: 15_000,
		})

		await expect
			.poll(
				async () => {
					const response = await api.get(`${OR}/client`, {
						params: { _search: created, _limit: '10' },
					})
					return ((await response.json()).results ?? []).some(
						(c: { name?: string }) => c.name === created,
					)
				},
				{ timeout: 15_000 },
			)
			.toBe(true)
		const cancelledSearch = await api.get(`${OR}/client`, {
			params: { _search: cancelled, _limit: '10' },
		})
		expect(
			((await cancelledSearch.json()).results ?? []).some(
				(c: { name?: string }) => c.name === cancelled,
			),
		).toBe(false)
	})

	/*
	 * @e2e lead-management::3-contact-is-scoped-to-the-client
	 */
	test("the contact field works without a client, offers only the chosen client's contacts, and a new client clears the old contact", async ({
		page,
	}) => {
		const dialog = await openNewLead(page)
		// No client yet: the contact field is there and usable.
		await expect(partyInput(dialog, 'contact')).toBeEnabled()

		await choose(page, dialog, 'client', `${RUN} Utrecht`)
		const contact = partyInput(dialog, 'contact')
		await contact.click()
		await contact.fill(RUN)
		await expect(page.getByRole('option', { name: `${RUN} Petra` })).toBeVisible(
			{ timeout: 15_000 },
		)
		await expect(page.getByRole('option', { name: `${RUN} Daan` })).toHaveCount(
			0,
		)
		await page.getByRole('option', { name: `${RUN} Petra` }).click()
		await expect(dialog.getByTestId('lead-form-contact')).toContainText(
			`${RUN} Petra`,
		)

		// Another client: Petra belonged to Utrecht and goes.
		await choose(page, dialog, 'client', `${RUN} Delft`)
		await expect(dialog.getByTestId('lead-form-contact')).not.toContainText(
			`${RUN} Petra`,
		)
		await contact.click()
		await contact.fill(RUN)
		await expect(page.getByRole('option', { name: `${RUN} Daan` })).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByRole('option', { name: `${RUN} Petra` })).toHaveCount(
			0,
		)
	})

	/*
	 * @e2e lead-management::a-new-lead-form
	 */
	test('the New lead form has no probability field', async ({ page }) => {
		const dialog = await openNewLead(page)
		// The form is complete (its last fields are there) before the absence counts.
		await expect(dialog.getByTestId('lead-form-stage')).toBeVisible()
		await expect(dialog.getByText('Expected close date')).toBeVisible()
		await expect(
			dialog.getByText(/probability|win chance|winkans/i),
		).toHaveCount(0)
		await expect(
			dialog.getByRole('spinbutton', { name: /probability|win chance/i }),
		).toHaveCount(0)
	})

	/*
	 * @e2e lead-management::nothing-to-signal
	 */
	test('a lead without signal lines shows no Signals card, one with lines shows them', async ({
		page,
	}) => {
		const quiet = await seed('lead', {
			title: `${RUN} Quiet`,
			pipeline: pipelineId,
			stage: firstStage,
			stageOrder: 1,
			status: 'open',
		})
		const noisy = await seed('lead', {
			title: `${RUN} Noisy`,
			pipeline: pipelineId,
			stage: firstStage,
			stageOrder: 1,
			status: 'open',
			signals: [
				{ text: 'Voorraad van het model is laag' },
				{ text: 'De prijslijst verloopt eind deze maand', tone: 'warning' },
			],
		})

		await gotoAppRoute(page, `/leads/${noisy}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		const card = page.getByTestId('lead-signals')
		await expect(card).toBeVisible({ timeout: 20_000 })
		await expect(card.getByTestId('lead-signal')).toHaveText([
			'Voorraad van het model is laag',
			'De prijslijst verloopt eind deze maand',
		])

		await gotoAppRoute(page, `/leads/${quiet}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		// The side column has rendered its other cards before the absence counts.
		await expect(
			page.getByTestId('cn-detail-page-side-side-win-chance'),
		).toBeVisible({ timeout: 20_000 })
		await expect(page.getByTestId('lead-signals')).toHaveCount(0)
		await expect(page.getByText('Signals', { exact: true })).toHaveCount(0)
	})
})
