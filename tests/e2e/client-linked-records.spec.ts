/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a client page lists of the records linked to it (contact persons,
 * leads, requests), and contact persons changed, moved, found and deleted.
 *
 *   @e2e client-management::display-linked-contact-persons
 *   @e2e client-management::display-linked-leads
 *   @e2e client-management::view-all-leads-for-a-client
 *   @e2e client-management::display-linked-requests
 *   @e2e client-management::view-all-requests-for-a-client
 *   @e2e client-management::update-a-contact-person-role
 *   @e2e client-management::reassign-a-contact-person-to-a-different-client
 *   @e2e client-management::search-contact-persons-by-name
 *   @e2e client-management::delete-a-contact-person
 *
 * Clients, contact persons, leads and requests are made through OpenRegister's
 * object API and removed afterwards; viewing, editing, searching and deleting
 * go through the page.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-detail-view
 * @spec openspec/specs/client-management/spec.md#requirement-client-to-lead-relationship
 * @spec openspec/specs/client-management/spec.md#requirement-client-to-request-relationship
 * @spec openspec/specs/client-management/spec.md#requirement-contact-person-update-and-deletion
 * @spec openspec/specs/client-management/spec.md#requirement-contact-person-list-and-search
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute, openDetailTab, openIndexSearch } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * A client.
 *
 * @param name The name, after the run prefix.
 * @param type person or organization.
 * @return The client's id.
 */
async function client(name: string, type = 'organization'): Promise<string> {
	return await create('client', {
		name: `${RUN} ${name}`,
		type,
		contactsUid: `e2e-clr-${RUN}-${made.length}`,
	})
}

/**
 * A contact person of a client.
 *
 * @param name The name, after the run prefix.
 * @param clientId The client.
 * @param extra Role, email and so on.
 * @return The contact's id.
 */
async function contact(
	name: string,
	clientId: string,
	extra: Record<string, unknown> = {},
): Promise<string> {
	return await create('contact', {
		name: `${RUN} ${name}`,
		client: clientId,
		contactsUid: `e2e-clr-${RUN}-${made.length}`,
		...extra,
	})
}

/**
 * The stored object.
 *
 * @param schema The schema slug.
 * @param id The object.
 * @return The object, or null when it is gone.
 */
async function stored(
	schema: string,
	id: string,
): Promise<Record<string, unknown> | null> {
	const response = await api.get(`${OR}/${schema}/${id}`)
	return response.ok() ? await response.json() : null
}

/**
 * Open a client page on one of its tabs.
 *
 * @param page The page.
 * @param id The client.
 * @param tab The tab label.
 * @return The tab's panel.
 */
async function clientTab(page: Page, id: string, tab: RegExp): Promise<Locator> {
	await gotoAppRoute(page, `/clients/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 60_000 })
	await openDetailTab(page, tab, 60_000)
	return page.getByRole('tabpanel', { name: tab })
}

/**
 * Open a contact person's page and its Edit dialog.
 *
 * @param page The page.
 * @param id The contact person.
 * @return The dialog.
 */
async function editContact(page: Page, id: string): Promise<Locator> {
	await gotoAppRoute(page, `/contacts/${id}`)
	await page
		.locator('#content-vue')
		.getByRole('button', { name: 'Edit', exact: true })
		.first()
		.click()
	const dialog = page.getByRole('dialog', { name: 'Edit' })
	await expect(
		dialog.getByRole('textbox', { name: 'Name', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	return dialog
}

test.describe("a client's linked records and its contact persons", () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('the Contact persons tab lists both contacts with name, role and e-mail, and offers Add', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client('Acme Corporation')
		await contact('Petra Jansen', id, {
			role: 'Sales Manager',
			email: `petra-${RUN}@acme.example`,
		})
		await contact('Mark de Groot', id, {
			role: 'CTO',
			email: `mark-${RUN}@acme.example`,
		})

		const panel = await clientTab(page, id, /^Contact persons/)
		const petra = panel
			.getByRole('row')
			.filter({ hasText: `${RUN} Petra Jansen` })
		const mark = panel
			.getByRole('row')
			.filter({ hasText: `${RUN} Mark de Groot` })
		await expect(petra).toContainText('Sales Manager', { timeout: 30_000 })
		await expect(petra).toContainText(`petra-${RUN}@acme.example`)
		await expect(mark).toContainText('CTO')
		await expect(mark).toContainText(`mark-${RUN}@acme.example`)
		await expect(
			panel.getByRole('button', { name: 'Add contact person' }),
		).toBeVisible()
	})

	test('the Sales tab lists every lead of the client with stage and value, and a lead opens its page', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the leads on',
		).toBeTruthy()
		const pipelineId = String(pipeline.id ?? pipeline['@self']?.id)
		const stages = ((pipeline.stages ?? []) as Array<{ name: string }>).map(
			(stage) => stage.name,
		)
		expect(stages.length, 'the pipeline has stages').toBeGreaterThan(1)
		const id = await client('Acme Person', 'person')
		const leads = [
			{ title: `${RUN} Acme Corp deal`, stage: stages[1], value: 5000 },
			{ title: `${RUN} Acme expansion`, stage: stages[0], value: 20000 },
			{ title: `${RUN} Acme service`, stage: stages[0], value: 750 },
		]
		const ids: string[] = []
		for (const lead of leads) {
			ids.push(
				await create('lead', {
					...lead,
					status: 'open',
					pipeline: pipelineId,
					client: id,
				}),
			)
		}

		const panel = await clientTab(page, id, /^Sales/)
		for (const lead of leads) {
			const row = panel.getByRole('row').filter({ hasText: lead.title })
			await expect(row, `${lead.title} is listed`).toHaveCount(1, {
				timeout: 30_000,
			})
			await expect(row).toContainText(lead.stage)
			await expect(row).toContainText(
				new RegExp(
					`${lead.value}|${lead.value.toLocaleString('en-US')}|${lead.value.toLocaleString('nl-NL')}`,
				),
			)
		}

		await panel
			.getByRole('row')
			.filter({ hasText: `${RUN} Acme expansion` })
			.getByText(`${RUN} Acme expansion`)
			.click()
		await expect(page).toHaveURL(new RegExp(`/leads/${ids[1]}`), {
			timeout: 30_000,
		})
		await expect(
			page
				.locator('main')
				.getByRole('heading', { name: `${RUN} Acme expansion` })
				.first(),
		).toBeVisible({ timeout: 60_000 })
	})

	test('the Tickets tab lists both requests with title and status, and a request opens its page', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await client('Gemeente Utrecht')
		const first = await create('ticket', {
			title: `${RUN} IT Support 42`,
			ticketType: 'request',
			status: 'new',
			client: id,
		})
		await create('ticket', {
			title: `${RUN} Nieuwe laptop`,
			ticketType: 'request',
			status: 'new',
			client: id,
		})

		const panel = await clientTab(page, id, /^Tickets/)
		const requests = panel.getByRole('region', { name: 'Requests' })
		for (const title of [`${RUN} IT Support 42`, `${RUN} Nieuwe laptop`]) {
			const row = requests.getByRole('row').filter({ hasText: title })
			await expect(row, `${title} is listed`).toHaveCount(1, {
				timeout: 30_000,
			})
			await expect(row).toContainText(/\bNew\b/)
		}

		await requests.getByText(`${RUN} IT Support 42`).click()
		await expect(page).toHaveURL(new RegExp(first), { timeout: 30_000 })
		await expect(
			page
				.locator('main')
				.getByRole('heading', { name: new RegExp(`${RUN} IT Support 42`) })
				.first(),
		).toBeVisible({ timeout: 60_000 })
	})

	test("a contact person's role changed in Edit is stored and in the audit trail", async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client('Gemeente Utrecht Rol')
		const jan = await contact('Jan Jansen', id, { role: 'Projectleider' })

		const dialog = await editContact(page, jan)
		await expect(dialog.getByRole('textbox', { name: /^Role/ })).toHaveValue(
			'Projectleider',
		)
		await dialog.getByRole('textbox', { name: /^Role/ }).fill('Programmamanager')
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })

		await expect
			.poll(async () => (await stored('contact', jan))?.role, {
				timeout: 15_000,
			})
			.toBe('Programmamanager')
		await page.reload()
		await expect(page.locator('main')).toContainText('Programmamanager', {
			timeout: 60_000,
		})
		const trail = await api.get(`${OR}/contact/${jan}/audit-trails`, {
			params: { _limit: '100' },
		})
		const entries = ((await trail.json()).results ?? []) as Array<
			Record<string, unknown>
		>
		expect(
			entries.some(
				(entry) =>
					entry.action === 'update'
					&& entry.user === ADMIN.username
					&& Object.keys(
						(entry.changed ?? {}) as Record<string, unknown>,
					).includes('role'),
			),
		).toBe(true)
	})

	test('a contact person moved to another client leaves the first client page and shows on the second', async ({
		page,
	}) => {
		test.setTimeout(180_000)
		const acme = await client('Acme Move')
		const techcorp = await client('TechCorp Move')
		const mark = await contact('Mark de Groot Move', acme, { role: 'CTO' })

		const dialog = await editContact(page, mark)
		const picker = dialog.getByRole('combobox', { name: /^Client/ })
		await picker.click()
		await picker.fill(`${RUN} TechCorp`)
		await page
			.getByRole('option')
			.filter({ hasText: `${RUN} TechCorp Move` })
			.first()
			.click()
		await dialog.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 30_000 })
		await expect
			.poll(async () => (await stored('contact', mark))?.client, {
				timeout: 15_000,
			})
			.toBe(techcorp)

		const onTechcorp = await clientTab(page, techcorp, /^Contact persons/)
		await expect(
			onTechcorp
				.getByRole('row')
				.filter({ hasText: `${RUN} Mark de Groot Move` }),
		).toHaveCount(1, { timeout: 30_000 })
		const onAcme = await clientTab(page, acme, /^Contact persons/)
		await expect(
			onAcme.getByRole('row').filter({ hasText: `${RUN} Mark de Groot Move` }),
		).toHaveCount(0, { timeout: 30_000 })
	})

	test('a search for a surname in the contact list finds those contacts and not the others', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const id = await client('Acme Search')
		await contact('Jan Jansen Zoek', id)
		await contact('Petra Jansen Zoek', id)
		await contact('Mark de Groot Zoek', id)

		await gotoAppRoute(page, '/contacts')
		const rows = page.locator('#content-vue table tbody tr')
		await expect(rows.first()).toBeVisible({ timeout: 60_000 })
		const field = await openIndexSearch(page)
		await field.fill(`${RUN} Jansen`)
		await expect(rows.filter({ hasText: `${RUN} Jan Jansen Zoek` })).toHaveCount(
			1,
			{ timeout: 30_000 },
		)
		await expect(
			rows.filter({ hasText: `${RUN} Petra Jansen Zoek` }),
		).toHaveCount(1)
		await expect(
			rows.filter({ hasText: `${RUN} Mark de Groot Zoek` }),
		).toHaveCount(0)
	})

	test('a contact person deleted from the contact list is gone from the client page', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const id = await client('Acme Delete')
		const petra = await contact('Petra Jansen Weg', id, { role: 'Inkoper' })

		await gotoAppRoute(page, '/contacts')
		const rows = page.locator('#content-vue table tbody tr')
		await expect(rows.first()).toBeVisible({ timeout: 60_000 })
		const field = await openIndexSearch(page)
		await field.fill(`${RUN} Petra Jansen Weg`)
		await expect(rows).toHaveCount(1, { timeout: 30_000 })
		await page
			.getByRole('button', { name: `Actions for ${RUN} Petra Jansen Weg` })
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const confirm = page
			.getByRole('dialog')
			.filter({ hasText: /delete/i })
			.last()
		await expect(confirm).toBeVisible({ timeout: 15_000 })
		await confirm
			.getByRole('button', { name: /^(Delete|Confirm|Yes)$/ })
			.last()
			.click()
		await expect
			.poll(async () => await stored('contact', petra), { timeout: 30_000 })
			.toBeNull()

		const panel = await clientTab(page, id, /^Contact persons/)
		await expect(
			panel.getByRole('button', { name: 'Add contact person' }),
		).toBeVisible({ timeout: 30_000 })
		await expect(panel.getByText(`${RUN} Petra Jansen Weg`)).toHaveCount(0)
	})
})
