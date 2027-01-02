/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client page and its contact persons: the Messages card and the Related
 * card before and after a contact person is added on the Contacts tab, a
 * refused create, a lead's Contacts list without an Add button, the Related
 * card on a client that other records point to, and the client create form
 * (readable Type values, the name it cannot do without).
 *
 *   @e2e client-management::a-client-without-contacts
 *   @e2e client-management::add-a-contact-person
 *   @e2e client-management::the-messages-card-after-a-contact-is-added
 *   @e2e client-management::the-related-card-after-a-contact-is-added
 *   @e2e client-management::the-create-is-refused
 *   @e2e client-management::the-contacts-of-a-lead
 *   @e2e client-management::a-client-with-linked-records
 *   @e2e client-management::the-contact-person-list-on-the-client-page
 *   @e2e client-management::creating-a-client
 *   @e2e client-management::fail-to-create-a-client-without-required-name
 *
 * Clients, leads and tickets are made through the OpenRegister API and removed
 * afterwards; the contact persons are added on the page.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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
	const id = String(body.id ?? body['@self']?.id ?? body.uuid)
	made.push({ schema, id })
	return id
}

/**
 * The objects of one schema whose field holds a value.
 *
 * @param schema The pipelinq schema slug.
 * @param field The field to filter on.
 * @param value The value it must hold.
 * @return The matching objects.
 */
async function find(
	schema: string,
	field: string,
	value: string,
): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/${schema}`, {
		params: { [field]: value, _limit: '50' },
	})
	expect(response.ok(), `reading ${schema}: ${response.status()}`).toBeTruthy()
	return (await response.json()).results ?? []
}

/**
 * A client with no contact persons, made for one test.
 *
 * @param name The client's name, after the run stamp.
 * @return The client's id.
 */
async function client(name: string): Promise<string> {
	return await create('client', {
		name: `${RUN} ${name}`,
		type: 'organization',
		contactsUid: `e2e-cpc-${RUN}-${made.length}`,
	})
}

/**
 * Open a client page and wait until its header shows.
 *
 * @param page The page.
 * @param id The client.
 */
async function openClient(page: Page, id: string): Promise<void> {
	await gotoAppRoute(page, `/clients/${id}`)
	await expect(page.getByTestId('cn-detail-page')).toBeVisible({ timeout: 30_000 })
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
}

/**
 * Open the Contact persons tab, which sits behind the More menu of the tab strip.
 *
 * @param page The client page.
 * @return The tab's contact person list.
 */
async function openContactPersons(page: Page): Promise<Locator> {
	const tab = page.getByRole('tab', { name: /Contact persons|Contactpersonen/ })
	if (!(await tab.isVisible())) {
		await page.getByTestId('cn-tabs-fit-more').click()
		await page.getByText(/^(Contact persons|Contactpersonen)$/).click()
	} else {
		await tab.click()
	}
	const list = page.getByRole('tabpanel', {
		name: /Contact persons|Contactpersonen/,
	})
	await expect(list).toBeVisible({ timeout: 20_000 })
	return list
}

/**
 * The Messages card of the client page.
 *
 * @param page The client page.
 * @return The card.
 */
function messagesCard(page: Page): Locator {
	return page.getByTestId('cn-body-section-component-messaging-conversation')
}

/**
 * The Related card of the client page.
 *
 * @param page The client page.
 * @return The card.
 */
function relatedCard(page: Page): Locator {
	return page.getByTestId('cn-detail-page-side-client-related')
}

test.describe('the client page and its contact persons', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}
		await api.dispose()
	})

	test('a client without contacts says so on its Messages card, and its Related card is empty', async ({
		page,
	}) => {
		const id = await client('Bakkerij de Korenschoof')
		await openClient(page, id)

		await expect(messagesCard(page)).toContainText(
			'No contacts are linked to this client yet. Add a contact to send messages.',
		)
		await expect(messagesCard(page)).not.toContainText('—')
		await expect(relatedCard(page)).toContainText('No relations yet')
	})

	test('a contact person added on the Contacts tab is created and the Messages and Related cards follow without a reload', async ({
		page,
	}) => {
		const id = await client('Drukkerij Lindeboom')
		await openClient(page, id)
		await expect(messagesCard(page)).toContainText(
			'No contacts are linked to this client yet.',
		)
		await expect(relatedCard(page)).toContainText('No relations yet')

		const navigations: string[] = []
		page.on('framenavigated', (frame) => {
			if (frame === page.mainFrame()) navigations.push(frame.url())
		})

		const list = await openContactPersons(page)
		await list
			.getByRole('button', {
				name: /Add contact person|Contactpersoon toevoegen/,
			})
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('#cn-form-name') })
		await expect(dialog).toBeVisible()
		const person = `${RUN} Fenna Bosman`
		await dialog.locator('#cn-form-name').fill(person)

		const created = page.waitForResponse(
			(r) =>
				r.url().includes('/api/contacts-sync/create')
				&& r.request().method() === 'POST',
		)
		await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		expect(
			(await created).status(),
			'the contact-first create answers',
		).toBeLessThan(300)
		await expect(dialog).toBeHidden({ timeout: 20_000 })

		// The contact exists with a contactsUid and is linked to the client.
		const contacts = await find('contact', 'client', id)
		const contact = contacts.find((c) => c.name === person)
		expect(contact, 'the new contact is linked to the client').toBeTruthy()
		made.push({ schema: 'contact', id: String(contact!.id) })
		expect(
			String(contact!.contactsUid ?? ''),
			'the contact has a contactsUid',
		).not.toBe('')

		// It shows in the Contacts list.
		await expect(list.getByText(person)).toBeVisible({ timeout: 20_000 })

		// The Messages card offers the new contact and no longer says none are linked.
		await expect(messagesCard(page)).not.toContainText(
			'No contacts are linked to this client yet.',
			{ timeout: 20_000 },
		)
		await expect(messagesCard(page)).toContainText(person)

		// The Related card lists it.
		await expect(relatedCard(page)).toContainText(person, { timeout: 20_000 })
		await expect(relatedCard(page)).not.toContainText('No relations yet')

		expect(navigations, 'the page did not reload').toEqual([])
	})

	test('a create the backend refuses shows the backend message in the dialog and reports no success', async ({
		page,
	}) => {
		const id = await client('Schildersbedrijf Ten Hove')
		await openClient(page, id)
		const list = await openContactPersons(page)

		const refusal = `Contacts is not reachable (${RUN})`
		await page.route('**/api/contacts-sync/create', async (route) => {
			await route.fulfill({
				status: 422,
				contentType: 'application/json',
				body: JSON.stringify({ message: refusal }),
			})
		})

		await list
			.getByRole('button', {
				name: /Add contact person|Contactpersoon toevoegen/,
			})
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.locator('#cn-form-name') })
		await dialog.locator('#cn-form-name').fill(`${RUN} Gerrit Haverkamp`)
		await dialog.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()

		await expect(dialog).toContainText(refusal, { timeout: 20_000 })
		await expect(dialog).toBeVisible()
		await expect(
			page
				.locator('.toastify')
				.filter({ hasText: /created|aangemaakt|saved|opgeslagen/i }),
		).toHaveCount(0)
		await expect(list.getByText(`${RUN} Gerrit Haverkamp`)).toHaveCount(0)
		expect(await find('contact', 'client', id)).toEqual([])
	})

	test("a lead's Contacts list offers no Add button", async ({ page }) => {
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the lead on',
		).toBeTruthy()
		const lead = await create('lead', {
			title: `${RUN} Kantoorinrichting`,
			status: 'open',
			pipeline: String(pipeline.id),
		})

		await gotoAppRoute(page, `/leads/${lead}`)
		await expect(page.getByTestId('cn-detail-page')).toBeVisible({
			timeout: 30_000,
		})
		const tab = page.getByRole('tab', { name: /^Contacts/ })
		if (!(await tab.isVisible())) {
			await page.getByTestId('cn-tabs-fit-more').click()
			await page.getByText(/^Contacts$/).click()
		} else {
			await tab.click()
		}
		const contactsList = page.getByRole('tabpanel', { name: /^Contacts/ })
		await expect(contactsList).toBeVisible({ timeout: 20_000 })
		await expect(contactsList).toContainText(
			'Nobody is linked to this deal yet.',
		)
		await expect(contactsList.getByRole('button')).toHaveCount(0)
	})

	test('a client that contacts, leads and requests point to lists them on the Related card beside the tab strip', async ({
		page,
	}) => {
		const id = await client('Installatiebedrijf Veenstra')
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		await create('contact', {
			name: `${RUN} Joost Veenstra`,
			client: id,
			contactsUid: `e2e-cpc-${RUN}-joost`,
		})
		await create('lead', {
			title: `${RUN} Zonnepanelen hal`,
			status: 'open',
			pipeline: String(pipeline.id),
			client: id,
		})
		await create('ticket', {
			title: `${RUN} Offerte warmtepomp`,
			ticketType: 'request',
			status: 'new',
			client: id,
		})

		await openClient(page, id)
		const related = relatedCard(page)
		await expect(related).toContainText(`${RUN} Joost Veenstra`, {
			timeout: 20_000,
		})
		await expect(related).toContainText(`${RUN} Zonnepanelen hal`)
		await expect(related).toContainText(`${RUN} Offerte warmtepomp`)

		// Beside the Records tab strip: to its right, and overlapping no other widget.
		const tabs = await page
			.getByTestId('cn-tabs-widget-stack')
			.first()
			.boundingBox()
		const card = await related.boundingBox()
		expect(tabs && card, 'both are drawn').toBeTruthy()
		expect(
			card!.x,
			'the Related card sits right of the tab strip',
		).toBeGreaterThanOrEqual(tabs!.x + tabs!.width - 1)
	})

	test('the client create form offers Person and Organisation and cannot be saved without a name', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/clients')
		await dismissWalkthrough(page)
		await dismissSupportDialog(page)
		await page.getByRole('button', { name: 'New client' }).click()
		const dialog = page.getByRole('dialog', { name: 'New client' })
		await expect(dialog).toBeVisible({ timeout: 20_000 })

		// The Type choice speaks words, not stored codes.
		const types = dialog.getByRole('radio')
		await expect(
			dialog.getByRole('radio', { name: 'Person', exact: true }),
		).toHaveCount(1)
		await expect(
			dialog.getByRole('radio', { name: 'Organisation', exact: true }),
		).toHaveCount(1)
		await expect(
			dialog.getByRole('radio', { name: /^(person|organization)$/ }),
		).toHaveCount(0)
		expect(await types.count()).toBe(2)
		await dialog
			.getByRole('radio', { name: 'Person', exact: true })
			.check({ force: true })

		// Without a name the form says the name is required and does not create.
		const before = (
			await (await api.get(`${OR}/client`, { params: { _limit: '1' } })).json()
		).total
		const name = dialog.getByRole('textbox', { name: /^Name/ })
		await name.fill(`${RUN} x`)
		await name.fill('')
		await name.blur()
		await expect(dialog).toContainText('Name is required')
		const save = dialog.getByRole('button', { name: 'Save', exact: true })
		await expect(save).toBeDisabled()
		await save.click({ force: true }).catch(() => undefined)
		await expect(dialog).toBeVisible()
		const after = (
			await (await api.get(`${OR}/client`, { params: { _limit: '1' } })).json()
		).total
		expect(after, 'no client was created').toBe(before)
	})
})

test.describe('the Add button of the contact person list speaks the interface language', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	let clientId = ''

	/**
	 * Set the signed-in admin's language and locale.
	 *
	 * @param value nl or en.
	 */
	async function speak(value: 'nl' | 'en'): Promise<void> {
		for (const key of ['language', 'locale']) {
			const response = await api.put(
				`/ocs/v2.php/cloud/users/${ADMIN.username}`,
				{ form: { key, value } },
			)
			expect(
				response.ok(),
				`setting ${key} to ${value}: ${response.status()}`,
			).toBeTruthy()
		}
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		clientId = await client('Kapsalon Knip')
	})

	test.afterAll(async () => {
		await speak('en')
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}
		made.length = 0
		await api.dispose()
	})

	test('English reads Add contact person, Dutch reads Contactpersoon toevoegen', async ({
		page,
	}) => {
		await speak('en')
		await openClient(page, clientId)
		let list = await openContactPersons(page)
		await expect(
			list.getByRole('button', { name: 'Add contact person', exact: true }),
		).toBeVisible()

		await speak('nl')
		await openClient(page, clientId)
		list = await openContactPersons(page)
		await expect(
			list.getByRole('button', {
				name: 'Contactpersoon toevoegen',
				exact: true,
			}),
		).toBeVisible()
		await expect(
			list.getByRole('button', { name: 'Add contact person', exact: true }),
		).toHaveCount(0)
	})
})
