/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mail in Nextcloud Mail becomes a ticket or a lead (mail-new-ticket-or-lead).
 *
 * Needs Nextcloud Mail with an account for the signed-in user whose inbox holds
 * the two mails in `fixtures/mail/` (GreenMail: point workspace-demo's
 * base/mail MAILBOXES at that folder and run its seed-mailboxes.sh, or preload
 * GreenMail standalone with `-Dgreenmail.preload.dir`). Without a Mail account
 * the spec skips.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const SHOTS = process.env.PIPELINQ_E2E_SHOTS || ''
const TICKET_MAIL = 'Vraag over mijn factuur'
const LEAD_MAIL = 'Offerte 40 taarten'
const BODY: Record<string, RegExp> = {
	[TICKET_MAIL]: /factuur 2026-114/,
	[LEAD_MAIL]: /jubileum/,
}

/**
 * A same-origin API call from the page, with the request token.
 *
 * @param page The page.
 * @param method The HTTP method.
 * @param url The URL.
 * @param body The JSON body.
 * @return The status and the parsed body.
 */
async function call(
	page: Page,
	method: string,
	url: string,
	body?: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
	return await page.evaluate(
		async ({ method, url, body }) => {
			const res = await fetch(url, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken:
						document
							.querySelector('head[data-requesttoken]')
							?.getAttribute('data-requesttoken') ?? '',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			try {
				return { status: res.status, body: JSON.parse(text) }
			} catch {
				return { status: res.status, body: { raw: text.slice(0, 300) } }
			}
		},
		{ method, url, body },
	)
}

/**
 * The id of an OpenRegister object.
 *
 * @param row The object.
 * @return The id.
 */
function idOf(row: Record<string, unknown>): string {
	return String(
		row.id ?? (row['@self'] as Record<string, unknown> | undefined)?.id ?? '',
	)
}

/**
 * The objects of a pipelinq schema with this title.
 *
 * @param page The page.
 * @param schema The schema slug.
 * @param title The title.
 * @return The rows.
 */
async function byTitle(
	page: Page,
	schema: string,
	title: string,
): Promise<Array<Record<string, unknown>>> {
	const res = await call(
		page,
		'GET',
		`${OBJECTS}/${schema}?_search=${encodeURIComponent(title)}&_limit=50`,
	)
	return ((res.body.results as Array<Record<string, unknown>>) || []).filter(
		(row) => row.title === title,
	)
}

/**
 * The names of the files on an object, sorted.
 *
 * @param page The page.
 * @param row The object.
 * @return The file names.
 */
async function filesOf(page: Page, row: Record<string, unknown>): Promise<string[]> {
	const self = row['@self'] as Record<string, unknown>
	const files = await call(
		page,
		'GET',
		`/index.php/apps/openregister/api/objects/${self.register}/${self.schema}/${idOf(row)}/files`,
	)
	return ((files.body.results as Array<Record<string, unknown>>) || [])
		.map((file) => String(file.title ?? file.name ?? ''))
		.sort()
}

/**
 * Open a mail in Mail and the OpenRegister panel beside it.
 *
 * @param page The page.
 * @param subject The mail's subject.
 */
async function openMail(page: Page, subject: string): Promise<void> {
	// Mail answers "Not found" for a thread opened while its first sync still
	// holds the mailbox; opening it again once the sync is done shows it.
	for (let attempt = 0; attempt < 3; attempt++) {
		await page.goto('/apps/mail/')
		await page.getByText(subject).first().click({ timeout: 60_000 })
		if (
			await page
				.getByText(BODY[subject])
				.first()
				.waitFor({ timeout: 15_000 })
				.then(
					() => true,
					() => false,
				)
		)
			break
	}
	await expect(page.getByText(BODY[subject]).first()).toBeVisible()
	const panel = page.getByRole('button', {
		name: /New ticket from this mail|Nieuw ticket uit deze mail/,
	})
	const opened = await panel.waitFor({ state: 'visible', timeout: 10_000 }).then(
		() => true,
		() => false,
	)
	if (!opened) {
		await page.getByRole('button', { name: /^Connections|^Koppelingen/ }).click()
	}
	await expect(panel).toBeVisible({ timeout: 30_000 })
}

test.describe('a mail becomes a ticket or a lead', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(240_000)

	const created: Array<[string, string]> = []
	let clientId = ''
	let contactId = ''

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await gotoAppRoute(page, '/clients')
		const accounts = await call(page, 'GET', '/index.php/apps/mail/api/accounts')
		test.skip(
			accounts.status !== 200
				|| !Array.isArray(accounts.body)
				|| accounts.body.length === 0,
			'Nextcloud Mail has no account with the fixture mails',
		)

		// Tickets are archival records and cannot be deleted, so the tests find
		// the record they made by what was not there before; leads are removed.
		for (const title of [TICKET_MAIL, LEAD_MAIL]) {
			for (const row of await byTitle(page, 'lead', title)) {
				await call(page, 'DELETE', `${OBJECTS}/lead/${idOf(row)}`)
			}
		}
		const contacts = await call(
			page,
			'GET',
			`${OBJECTS}/contact?email=anna%40bakkerij-korenschoof.nl&_limit=20`,
		)
		for (const row of (contacts.body.results as Array<Record<string, unknown>>)
			|| []) {
			await call(page, 'DELETE', `${OBJECTS}/contact/${idOf(row)}`)
		}

		const stamp = Date.now()
		const client = await call(page, 'POST', `${OBJECTS}/client`, {
			name: 'Bakkerij de Korenschoof',
			type: 'organization',
			contactsUid: `e2e-mail-client-${stamp}`,
		})
		expect(client.status, 'creating the client').toBeLessThan(300)
		clientId = idOf(client.body)
		const contact = await call(page, 'POST', `${OBJECTS}/contact`, {
			name: 'Anna de Bakker',
			email: 'anna@bakkerij-korenschoof.nl',
			client: clientId,
			contactsUid: `e2e-mail-contact-${stamp}`,
		})
		expect(contact.status, 'creating the contact').toBeLessThan(300)
		contactId = idOf(contact.body)
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await gotoAppRoute(page, '/clients')
		for (const [schema, id] of created) {
			if (schema !== 'ticket')
				await call(page, 'DELETE', `${OBJECTS}/${schema}/${id}`)
		}
		if (contactId) await call(page, 'DELETE', `${OBJECTS}/contact/${contactId}`)
		if (clientId) await call(page, 'DELETE', `${OBJECTS}/client/${clientId}`)
		await page.close()
	})

	test('the panel offers both, and a ticket keeps the mail and its attachment', async ({
		page,
	}) => {
		await openMail(page, TICKET_MAIL)
		const before = new Set(
			(await byTitle(page, 'ticket', TICKET_MAIL)).map(idOf),
		)
		await expect(
			page.getByRole('button', {
				name: /New lead from this mail|Nieuwe lead uit deze mail/,
			}),
		).toBeVisible()
		if (SHOTS) await page.screenshot({ path: `${SHOTS}/1-mail-panel.png` })

		await page
			.getByRole('button', {
				name: /New ticket from this mail|Nieuw ticket uit deze mail/,
			})
			.click()
		const dialog = page.getByRole('dialog').filter({
			hasText: /New ticket from this mail|Nieuw ticket uit deze mail/,
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(
			dialog
				.locator('input')
				.filter({ hasNot: page.locator('[type=search]') })
				.first(),
		).toHaveValue(TICKET_MAIL)
		await expect(dialog).toContainText('Bakkerij de Korenschoof')
		await expect(dialog).toContainText('Anna de Bakker')
		if (SHOTS) await page.screenshot({ path: `${SHOTS}/2-ticket-dialog.png` })

		await dialog
			.getByRole('button', { name: /^\s*(Create|Aanmaken)\s*$/ })
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const made = async () =>
			(await byTitle(page, 'ticket', TICKET_MAIL)).filter(
				(row) => !before.has(idOf(row)),
			)
		await expect
			.poll(async () => (await made()).length, { timeout: 30_000 })
			.toBe(1)
		const [ticket] = await made()
		created.push(['ticket', idOf(ticket)])
		expect(ticket).toMatchObject({
			ticketType: 'request',
			channel: 'email',
			status: 'new',
			contact: contactId,
			client: clientId,
		})

		await expect
			.poll(async () => await filesOf(page, ticket), { timeout: 30_000 })
			.toEqual([`${TICKET_MAIL}.eml`, 'factuur-2026-114.pdf'])

		await expect(
			page.getByRole('region', { name: /^(Connected to|Gekoppeld aan)$/ }),
		).toContainText(TICKET_MAIL, { timeout: 30_000 })
		if (SHOTS) await page.screenshot({ path: `${SHOTS}/3-ticket-connected.png` })
	})

	test('a lead lands in the default pipeline', async ({ page }) => {
		await openMail(page, LEAD_MAIL)
		await page
			.getByRole('button', {
				name: /New lead from this mail|Nieuwe lead uit deze mail/,
			})
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: /New lead from this mail|Nieuwe lead uit deze mail/ })
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await expect(dialog).toContainText('Sales')
		if (SHOTS) await page.screenshot({ path: `${SHOTS}/4-lead-dialog.png` })

		await dialog
			.getByRole('button', { name: /^\s*(Create|Aanmaken)\s*$/ })
			.click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect
			.poll(async () => (await byTitle(page, 'lead', LEAD_MAIL)).length, {
				timeout: 30_000,
			})
			.toBe(1)
		const [lead] = await byTitle(page, 'lead', LEAD_MAIL)
		created.push(['lead', idOf(lead)])
		expect(lead).toMatchObject({ source: 'email', status: 'open' })
		const pipelines = await call(
			page,
			'GET',
			`${OBJECTS}/pipeline?isDefault=true&_limit=5`,
		)
		const defaults = (
			(pipelines.body.results as Array<Record<string, unknown>>) || []
		).map(idOf)
		expect(defaults).toContain(String(lead.pipeline))
		await expect
			.poll(async () => await filesOf(page, lead), { timeout: 30_000 })
			.toEqual([`${LEAD_MAIL}.eml`])
	})

	test('a mail connected to an existing lead is filed on it', async ({ page }) => {
		await openMail(page, LEAD_MAIL)
		const title = `E2E Feestzaal De Linde ${Date.now()}`
		const pipelines = await call(
			page,
			'GET',
			`${OBJECTS}/pipeline?isDefault=true&_limit=1`,
		)
		const pipeline = idOf(
			((pipelines.body.results as Array<Record<string, unknown>>) || [])[0]
				|| {},
		)
		const made = await call(page, 'POST', `${OBJECTS}/lead`, {
			title,
			pipeline,
			status: 'open',
		})
		expect(made.status, 'creating the lead').toBeLessThan(300)
		created.push(['lead', idOf(made.body)])
		expect(await filesOf(page, made.body)).toEqual([])

		await page.getByRole('searchbox', { name: 'Lead' }).fill(title)
		const result = page.getByRole('option').filter({ hasText: title })
		await expect(result).toBeVisible({ timeout: 30_000 })
		await result.click()

		await expect
			.poll(async () => await filesOf(page, made.body), { timeout: 30_000 })
			.toEqual([`${LEAD_MAIL}.eml`])
		await expect(
			page.getByRole('region', { name: /^(Connected to|Gekoppeld aan)$/ }),
		).toContainText(title, { timeout: 30_000 })
		if (SHOTS)
			await page.screenshot({ path: `${SHOTS}/5-existing-lead-connected.png` })
	})

	test('closing the dialog makes nothing', async ({ page }) => {
		await openMail(page, LEAD_MAIL)
		const before = (await byTitle(page, 'ticket', LEAD_MAIL)).length
		await page
			.getByRole('button', {
				name: /New ticket from this mail|Nieuw ticket uit deze mail/,
			})
			.click()
		const dialog = page.getByRole('dialog').filter({
			hasText: /New ticket from this mail|Nieuw ticket uit deze mail/,
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog
			.getByRole('button', { name: /^\s*(Cancel|Annuleren)\s*$/ })
			.click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })
		expect((await byTitle(page, 'ticket', LEAD_MAIL)).length).toBe(before)
	})

	test('a mail that cannot be filed leaves the ticket connected', async ({
		page,
	}) => {
		// REQ-MTL-003 Filing fails: filing is server-side (MailConnectedListener),
		// so the failure is a mail pipelinq cannot read for this person. The
		// connection is saved, nothing is filed, and the failure is only logged.
		await gotoAppRoute(page, '/clients')
		const accounts = await call(page, 'GET', '/index.php/apps/mail/api/accounts')
		const account =
			(accounts.body as unknown as Array<Record<string, unknown>>)[0] || {}
		const link = `${String(account.accountId ?? account.id)}/999999999`
		const title = `E2E unreadable mail ${Date.now()}`
		const made = await call(page, 'POST', `${OBJECTS}/ticket`, {
			title,
			ticketType: 'request',
			status: 'new',
			channel: 'email',
		})
		expect(made.status, 'creating the ticket').toBeLessThan(300)
		created.push(['ticket', idOf(made.body)])

		const connected = await call(
			page,
			'POST',
			`/index.php/apps/openregister/api/v1/objects/${idOf(made.body)}/_linked/mail`,
			{ id: link },
		)
		expect(connected.status, 'connecting the mail').toBeLessThan(300)

		const ticket = (
			await call(page, 'GET', `${OBJECTS}/ticket/${idOf(made.body)}`)
		).body
		expect((ticket['@self'] as Record<string, unknown>).mail).toContain(link)
		expect(await filesOf(page, ticket)).toEqual([])
	})
})
