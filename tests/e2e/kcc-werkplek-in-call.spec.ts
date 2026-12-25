/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The contact centre page of the simple structure while a call is on
 * (board PqWorkspaceCustomer): the title names the caller, the header marks
 * the call, the next steps are tiles, and the client's cards are drawn in
 * three columns with the board's titles and as rows.
 *
 * Covers, from openspec/specs/kcc-werkplek:
 *   "Sanne calls"
 *   "Board PqWorkspaceCustomer three columns"
 *   "Board PqWorkspaceCustomer next step tiles"
 *   "Board PqWorkspaceCustomer in-call header"
 *   "Board PqWorkspaceCustomer card titles"
 *   "Board PqWorkspaceCustomer lists as rows"
 *   "A call is on"
 *   "No call"
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const STAMP = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

/**
 * Serve every pipelinq page with the simple structure, whatever the instance
 * is set to, by rewriting the page's initial state.
 *
 * @param page The page.
 */
async function withSimpleStructure(page: Page): Promise<void> {
	await page.route(/\/apps\/pipelinq(\/|$|\?)/, async (route) => {
		if (route.request().resourceType() !== 'document') {
			await route.fallback()
			return
		}
		const response = await route.fetch()
		let body = await response.text()
		for (const [key, value] of Object.entries({
			menu_structure: 'simple',
			menu_modules: '',
		})) {
			const input = new RegExp(
				`(<input[^>]*id="initial-state-pipelinq-${key}"[^>]*value=")[^"]*(")`,
			)
			if (!input.test(body)) {
				throw new Error(`The served page carries no initial state "${key}".`)
			}
			body = body.replace(
				input,
				`$1${Buffer.from(JSON.stringify(value)).toString('base64')}$2`,
			)
		}
		await route.fulfill({ response, body })
	})
}

/**
 * Call an API from the signed-in page, with its request token.
 *
 * @param page The page.
 * @param method The HTTP method.
 * @param url The URL.
 * @param body The JSON body, if any.
 * @return The status and the parsed body.
 */
async function api(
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
			let parsed: Record<string, unknown>
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = { raw: text.slice(0, 300) }
			}
			return { status: res.status, body: parsed }
		},
		{ method, url, body },
	)
}

/**
 * The id of an OpenRegister answer.
 *
 * @param body The answer.
 * @return The id.
 */
function idOf(body: Record<string, unknown>): string {
	const self = body['@self'] as Record<string, unknown> | undefined
	return String(body.id ?? self?.id ?? body.uuid)
}

/**
 * Create an object, retrying while the store answers 503 "busy, try again".
 *
 * @param page The page.
 * @param schema The schema slug.
 * @param body The object.
 * @return The id of the new object.
 */
async function create(
	page: Page,
	schema: string,
	body: Record<string, unknown>,
): Promise<string> {
	let res = await api(page, 'POST', `${OBJECTS}/${schema}`, body)
	for (let attempt = 0; attempt < 5 && res.status === 503; attempt++) {
		await page.waitForTimeout(1000)
		res = await api(page, 'POST', `${OBJECTS}/${schema}`, body)
	}
	expect(res.status, JSON.stringify(res.body).slice(0, 300)).toBeLessThan(300)
	return idOf(res.body)
}

/**
 * The dashboard card titled `title`.
 *
 * @param page The page.
 * @param title The card's title.
 * @return The card.
 */
function card(page: Page, title: string): Locator {
	return page
		.locator('#content-vue .grid-stack-item')
		.filter({
			has: page.getByRole('heading', { name: title, exact: true }),
		})
		.first()
}

test.describe('the contact centre page in a call (simple structure)', () => {
	test.setTimeout(150_000)

	const created: string[] = []
	let clientId = ''
	let clientName = ''
	const requestTitle = `In-call request ${STAMP}`

	test.beforeEach(async ({ page }) => {
		await withSimpleStructure(page)
		await gotoAppRoute(page, '/werkplek')
		if (clientId !== '') {
			return
		}
		clientName = `Sanne de Vries ${STAMP}`
		clientId = await create(page, 'client', {
			name: clientName,
			type: 'person',
			contactsUid: `e2e-incall-${STAMP}`,
		})
		created.push(`client/${clientId}`)
		const ticketId = await create(page, 'ticket', {
			title: requestTitle,
			ticketType: 'request',
			status: 'new',
			channel: 'telefoon',
			client: clientId,
			slaDeadline: '2030-10-11T12:00:00+00:00',
		})
		created.unshift(`ticket/${ticketId}`)
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await gotoAppRoute(page, '/werkplek')
		for (const path of created) {
			await api(page, 'DELETE', `${OBJECTS}/${path}`)
		}
		await page.close()
	})

	/**
	 * Open the page as the agent who picked up a call from the client.
	 *
	 * @param page The page.
	 */
	async function takeCall(page: Page): Promise<void> {
		await gotoAppRoute(page, `/werkplek?client=${clientId}&call=active`)
		await expect(page.getByTestId('werkplek-call-timer')).toBeVisible({
			timeout: 30_000,
		})
	}

	// @e2e kcc-werkplek::sanne-calls
	test('titles the page after the caller and names them in "Who is it" with a link to their customer page', async ({
		page,
	}) => {
		await takeCall(page)
		const content = page.locator('#content-vue')
		await expect(
			content
				.getByRole('heading', {
					name: `Call with ${clientName}`,
					exact: true,
				})
				.first(),
		).toBeVisible({ timeout: 30_000 })

		const who = card(page, 'Who is it')
		await expect(who).toBeVisible()
		const nameLink = who
			.getByRole('link', { name: clientName, exact: true })
			.first()
		await expect(nameLink).toBeVisible({ timeout: 30_000 })
		await expect(nameLink).toHaveAttribute('href', new RegExp(`${clientId}`))
	})

	// @e2e kcc-werkplek::board-pqworkspacecustomer-in-call-header
	test('marks the call in the header: the running time as a chip and the pills "Phone, incoming" and "Identified"', async ({
		page,
	}) => {
		await takeCall(page)
		const timer = page.getByTestId('werkplek-call-timer')
		await expect(timer).toHaveText(/\d+:\d{2}/)
		const content = page.locator('#content-vue')
		await expect(
			content.getByText('Phone, incoming', { exact: true }).first(),
		).toBeVisible()
		await expect(
			content.getByText('Identified', { exact: true }).first(),
		).toBeVisible()

		// Ending the call takes the chip and the pills away.
		await page.getByTestId('werkplek-call-end').click()
		await expect(timer).toHaveCount(0)
		await expect(
			content.getByText('Phone, incoming', { exact: true }),
		).toHaveCount(0)
		await expect(content.getByText('Identified', { exact: true })).toHaveCount(0)
	})

	// @e2e kcc-werkplek::board-pqworkspacecustomer-three-columns
	test('draws "Who is it" left, the contact form in the middle and the knowledge base right', async ({
		page,
	}) => {
		await takeCall(page)
		const who = card(page, 'Who is it')
		const form = card(page, 'This contact moment')
		const knowledge = card(page, 'Knowledge base')
		await expect(who).toBeVisible({ timeout: 30_000 })
		await expect(form).toBeVisible()
		await expect(knowledge).toBeVisible()
		const [w, f, k] = await Promise.all([
			who.boundingBox(),
			form.boundingBox(),
			knowledge.boundingBox(),
		])
		expect(w && f && k, 'all three cards have a box').toBeTruthy()
		// Three columns side by side, in that order, on one row.
		expect(w!.x + w!.width).toBeLessThanOrEqual(f!.x + 1)
		expect(f!.x + f!.width).toBeLessThanOrEqual(k!.x + 1)
		expect(Math.abs(w!.y - f!.y)).toBeLessThan(8)
		expect(Math.abs(f!.y - k!.y)).toBeLessThan(8)
	})

	// @e2e kcc-werkplek::a-call-is-on
	test("in a call draws the three columns at the board's widths: the middle one 415 to the outer ones' 332", async ({
		page,
	}) => {
		await takeCall(page)
		const who = card(page, 'Who is it')
		const form = card(page, 'This contact moment')
		const knowledge = card(page, 'Knowledge base')
		await expect(who).toBeVisible({ timeout: 30_000 })
		await expect(form).toBeVisible()
		await expect(knowledge).toBeVisible()
		const [w, f, k] = await Promise.all([
			who.boundingBox(),
			form.boundingBox(),
			knowledge.boundingBox(),
		])
		expect(w && f && k, 'all three cards have a box').toBeTruthy()
		// 332px : 415px : 332px on the 1120px content width, whatever the window: the middle
		// column is 1.25 times an outer one and the two outer ones are as wide as each other.
		expect(f!.width / w!.width).toBeGreaterThan(1.2)
		expect(f!.width / w!.width).toBeLessThan(1.3)
		expect(Math.abs(k!.width - w!.width)).toBeLessThan(3)
	})

	// @e2e kcc-werkplek::no-call
	test('without a call keeps the twelve equal shares: the four numbers, three shares each, are equally wide and evenly spaced', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const content = page.locator('#content-vue')
		await expect(content.getByTestId('werkplek-call-timer')).toHaveCount(0)
		const numbers = content.locator('.grid-stack-item[gs-w="3"]')
		await expect(numbers.first()).toBeVisible({ timeout: 30_000 })
		await expect(numbers).toHaveCount(4)
		const boxes = (
			await Promise.all([0, 1, 2, 3].map((i) => numbers.nth(i).boundingBox()))
		)
			.map((box) => box!)
			.sort((one, other) => one.x - other.x)
		// Twelve equal shares give every three-share card the same width and
		// the same step; the call's column weights (352 : 435 : 352) would not.
		for (const box of boxes) {
			expect(Math.abs(box.width - boxes[0].width)).toBeLessThan(2)
			expect(Math.abs(box.y - boxes[0].y)).toBeLessThan(2)
		}
		const step = boxes[1].x - boxes[0].x
		expect(Math.abs(boxes[2].x - boxes[1].x - step)).toBeLessThan(2)
		expect(Math.abs(boxes[3].x - boxes[2].x - step)).toBeLessThan(2)
	})

	// @e2e kcc-werkplek::board-pqworkspacecustomer-card-titles
	test('opens the middle column with "This contact moment" above "Open matters"; without a call neither card is drawn', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const content = page.locator('#content-vue')
		await expect(
			content
				.getByRole('heading', { name: 'Start a contact', exact: true })
				.first(),
		).toBeAttached({ timeout: 30_000 })
		await expect(
			content.getByRole('heading', {
				name: 'This contact moment',
				exact: true,
			}),
		).toHaveCount(0)
		await expect(
			content.getByRole('heading', { name: 'Open matters', exact: true }),
		).toHaveCount(0)

		await takeCall(page)
		const form = card(page, 'This contact moment')
		const matters = card(page, 'Open matters')
		await expect(form).toBeVisible({ timeout: 30_000 })
		await expect(matters).toBeVisible()
		const [f, m] = await Promise.all([form.boundingBox(), matters.boundingBox()])
		expect(Math.abs(f!.x - m!.x)).toBeLessThan(2)
		expect(f!.y + f!.height).toBeLessThanOrEqual(m!.y + 1)
	})

	// @e2e kcc-werkplek::board-pqworkspacecustomer-next-step-tiles
	test('offers the next steps as tiles; "Call back" opens the callback form with the client on the line', async ({
		page,
	}) => {
		await takeCall(page)
		const content = page.locator('#content-vue')
		for (const label of [
			'New request',
			'Call back',
			'Book an appointment',
			'To the back office',
			'Register a complaint',
			'Another channel',
		]) {
			await expect(
				content.getByRole('button', { name: label, exact: true }).first(),
			).toBeVisible({ timeout: 30_000 })
		}

		const save = page.waitForRequest(
			(r) =>
				r.method() === 'POST'
				&& /\/objects\/pipelinq\/crmTask/.test(r.url()),
			{ timeout: 30_000 },
		)
		await content
			.getByRole('button', { name: 'Call back', exact: true })
			.first()
			.click()
		const dialog = page
			.getByRole('dialog')
			.filter({ hasText: 'Plan a callback' })
			.first()
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		await dialog.getByRole('textbox').first().fill(`Callback ${STAMP}`)
		await dialog
			.getByRole('button', { name: /^(Save|Create|Add)$/ })
			.first()
			.click()
		const body = (await save).postDataJSON() as Record<string, unknown>
		expect(body.clientId).toBe(clientId)
		expect(body.type).toBe('callbackRequest')
		const answer = await (await save).response()
		if (answer && answer.status() < 300) {
			const json = (await answer.json()) as Record<string, unknown>
			created.unshift(`crmTask/${idOf(json)}`)
		}
	})

	// @e2e kcc-werkplek::board-pqworkspacecustomer-lists-as-rows
	test("lists the client's request as a row with its deadline pill, and the header offers ending the call instead of logging contact", async ({
		page,
	}) => {
		await takeCall(page)
		const matters = card(page, 'Open matters')
		await expect(matters).toBeVisible({ timeout: 30_000 })
		const row = matters.getByText(requestTitle, { exact: true }).first()
		await expect(row).toBeVisible({ timeout: 30_000 })
		// Rows, not a table: no table head in the card.
		await expect(matters.locator('thead, [role="columnheader"]')).toHaveCount(0)
		// An open request with an SLA deadline carries "By {date}" (11 October here).
		const rowLink = matters
			.getByRole('link')
			.filter({ hasText: requestTitle })
			.first()
		await expect(rowLink).toContainText(/By (Oct 11|11 Oct)/)
		await expect(rowLink).not.toContainText('Done')

		await expect(page.getByTestId('werkplek-call-end')).toBeVisible()
		await expect(
			page
				.locator('#content-vue')
				.getByRole('button', { name: 'Log contact', exact: true }),
		).toHaveCount(0)
	})
})

test.describe('the contact centre dashboard (simple structure)', () => {
	test.setTimeout(150_000)

	const created: string[] = []
	const mineTitle = `Waiting on me ${STAMP}`
	const newTitle = `Just in ${STAMP}`

	test.beforeEach(async ({ page }) => {
		await withSimpleStructure(page)
		await gotoAppRoute(page, '/werkplek')
		if (created.length > 0) {
			return
		}
		const mine = await create(page, 'ticket', {
			title: mineTitle,
			ticketType: 'request',
			status: 'new',
			channel: 'telefoon',
			assignee: 'admin',
		})
		const moved = await api(page, 'PATCH', `${OBJECTS}/ticket/${mine}`, {
			status: 'in_progress',
		})
		expect(moved.status, JSON.stringify(moved.body).slice(0, 300)).toBeLessThan(
			300,
		)
		const fresh = await create(page, 'ticket', {
			title: newTitle,
			ticketType: 'request',
			status: 'new',
			channel: 'telefoon',
			assignee: 'admin',
		})
		created.push(`ticket/${mine}`, `ticket/${fresh}`)
		await page.reload()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await gotoAppRoute(page, '/werkplek')
		for (const path of created) {
			await api(page, 'DELETE', `${OBJECTS}/${path}`)
		}
		await page.close()
	})

	// @e2e kcc-werkplek::waiting-for-me
	test('the number "Waiting for me" opens the tickets list on the reader\'s tickets in progress', async ({
		page,
	}) => {
		const content = page.locator('#content-vue')
		const stat = content
			.locator('.grid-stack-item[gs-w="3"], .grid-stack-item')
			.filter({ has: page.getByText('Waiting for me', { exact: true }) })
			.filter({ hasText: /longer than 2 days/ })
			.first()
		await expect(stat).toBeVisible({ timeout: 30_000 })
		await stat.getByText('Waiting for me', { exact: true }).first().click()
		await expect(page).toHaveURL(/status=in_progress/, { timeout: 30_000 })
		await expect(page).toHaveURL(/assignee=/)
		await expect(
			content.getByText(mineTitle, { exact: true }).first(),
		).toBeVisible({ timeout: 30_000 })
		// The same filter: a new ticket of the reader is not on it.
		await expect(content.getByText(newTitle, { exact: true })).toHaveCount(0)
	})

	// @e2e kcc-werkplek::the-dashboard-at-desk-width
	test("draws the reader's own work left over eight columns and what they look up right over four, with type pills on the waiting rows", async ({
		page,
	}) => {
		const content = page.locator('#content-vue')
		const item = (title: string, rows: boolean): Locator => {
			const base = content.locator('.grid-stack-item').filter({
				has: page.getByRole('heading', { name: title, exact: true }),
			})
			// The list cards, not the number cards of the same name, which carry a caption.
			return rows
				? base.filter({ hasNotText: /due today|longer than 2 days/ }).first()
				: base.first()
		}
		const waiting = item('Waiting for me', true)
		const perChannel = item('Contact today per channel', false)
		const callbacks = item('Callback requests', true)
		const latest = item('Latest contact', true)
		await expect(waiting).toBeVisible({ timeout: 30_000 })
		for (const card of [perChannel, callbacks, latest]) {
			await expect(card).toBeVisible()
		}
		await expect(waiting).toHaveAttribute('gs-w', '8')
		await expect(perChannel).toHaveAttribute('gs-w', '8')
		await expect(callbacks).toHaveAttribute('gs-w', '4')
		await expect(latest).toHaveAttribute('gs-w', '4')
		const [w, c] = await Promise.all([
			waiting.boundingBox(),
			callbacks.boundingBox(),
		])
		expect(w!.x + w!.width).toBeLessThanOrEqual(c!.x + 1)

		// Each waiting row carries the ticket's type as a pill (the five oldest are listed; the seeded one makes it non-empty).
		const rows = waiting.getByRole('listitem')
		await expect(rows.first()).toBeVisible({ timeout: 30_000 })
		const count = await rows.count()
		for (let i = 0; i < count; i++) {
			await expect(rows.nth(i)).toContainText(
				/Request|Complaint|Public-space report|Contact moment/,
			)
		}
	})
})
