/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Customer Support werkplek: its declarative layout, the availability
 * toggle in the page's action bar, and the client in focus driving the
 * client-overview widgets.
 *
 * Covers, from openspec/specs/kcc-werkplek:
 *   "Declarative dashboard with separate work widgets"
 *   "Standard chrome carries the availability toggle"
 *   "Selecting a client reveals their overview"
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const STAMP = Date.now().toString(36)
const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'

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
 * @return The status and the parsed body of the last attempt.
 */
async function create(
	page: Page,
	schema: string,
	body: Record<string, unknown>,
): Promise<{ status: number; body: Record<string, unknown> }> {
	let res = await api(page, 'POST', `${OBJECTS}/${schema}`, body)
	for (let attempt = 0; attempt < 5 && res.status === 503; attempt++) {
		await page.waitForTimeout(1000)
		res = await api(page, 'POST', `${OBJECTS}/${schema}`, body)
	}
	return res
}

test.describe('the Customer Support werkplek', () => {
	test.setTimeout(120_000)

	// @e2e kcc-werkplek::declarative-dashboard-with-separate-work-widgets
	test('is one dashboard page with a header, an action bar and separate Requests and Tasks widgets', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const content = page.locator('#content-vue')

		// One standard page header, titled by the manifest.
		await expect(
			content
				.getByRole('heading', { name: 'Customer Support', exact: true })
				.first(),
		).toBeVisible({ timeout: 30_000 })

		// Requests and Tasks are two widgets, each with its own heading, not one fused inbox.
		const requests = content.getByRole('heading', {
			name: 'Requests',
			exact: true,
		})
		const tasks = content.getByRole('heading', { name: 'Tasks', exact: true })
		await expect(requests).toHaveCount(1)
		await expect(tasks).toHaveCount(1)
		await expect(requests).toBeVisible()
		await expect(tasks).toBeVisible()
		await expect(content.getByRole('heading', { name: /inbox/i })).toHaveCount(0)

		// The action bar's primary action sits fully inside the viewport, not clipped off it.
		const newRequest = content
			.getByRole('button', { name: 'New Request' })
			.first()
		await expect(newRequest).toBeVisible()
		const box = await newRequest.boundingBox()
		const viewport = page.viewportSize()
		expect(box, 'New Request has a box').not.toBeNull()
		expect(box!.x).toBeGreaterThanOrEqual(0)
		expect(box!.x + box!.width).toBeLessThanOrEqual(viewport!.width)

		// One scroll region: the work widgets do not each scroll on their own.
		const ownScrollers = await content
			.locator('.cn-dashboard-page *')
			.evaluateAll(
				(nodes) =>
					nodes.filter((n) => {
						const style = getComputedStyle(n)
						return (
							/(auto|scroll)/.test(style.overflowY)
							&& n.scrollHeight > n.clientHeight + 1
							&& n.clientHeight > 400
						)
					}).length,
			)
		expect(ownScrollers).toBe(0)
	})

	// @e2e kcc-werkplek::standard-chrome-carries-the-availability-toggle
	test('carries the availability toggle in its header action bar, read from the werkplek state', async ({
		page,
	}) => {
		const stateRead = page.waitForResponse(
			(r) =>
				r.url().includes('/apps/pipelinq/api/kcc-werkplek/state')
				&& r.request().method() === 'GET',
		)
		await gotoAppRoute(page, '/werkplek')
		const state = await stateRead
		expect(state.status()).toBe(200)
		const body = (await state.json()) as {
			agentProfile?: { isAvailable?: boolean }
		}
		const available = Boolean(body.agentProfile?.isAvailable)

		const toggle = page.locator(
			'.werkplek-header-actions .werkplek-agent-status__toggle',
		)
		await expect(toggle).toBeVisible({ timeout: 30_000 })
		// Hydrated from the state answer, not left at the default.
		await expect(toggle).toHaveAttribute('aria-pressed', String(available))
		await expect(toggle).toContainText(available ? 'Available' : 'Unavailable')
	})

	// @e2e kcc-werkplek::selecting-a-client-reveals-their-overview
	test("shows the chosen client's requests in the client overview", async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const name = `Werkplek Client ${STAMP}`
		const requestTitle = `Werkplek request ${STAMP}`
		const created: string[] = []
		const client = await create(page, 'client', {
			name,
			type: 'person',
			contactsUid: `e2e-wp-${STAMP}`,
		})
		expect(
			client.status,
			JSON.stringify(client.body).slice(0, 300),
		).toBeLessThan(300)
		const clientId = idOf(client.body)
		const ticket = await create(page, 'ticket', {
			title: requestTitle,
			ticketType: 'request',
			status: 'new',
			channel: 'telefoon',
			client: clientId,
		})
		expect(
			ticket.status,
			JSON.stringify(ticket.body).slice(0, 300),
		).toBeLessThan(300)
		created.push(`ticket/${idOf(ticket.body)}`, `client/${clientId}`)

		try {
			await page.reload()
			const content = page.locator('#content-vue')
			const overview = content
				.locator('.cn-dashboard-page, [data-testid="cn-app-root"]')
				.first()
			await expect(
				content.getByRole('heading', {
					name: 'Client requests',
					exact: true,
				}),
			).toBeVisible({ timeout: 30_000 })
			// Another client is in focus first: our request is not listed yet.
			await expect(overview.getByText(requestTitle)).toHaveCount(0)

			const select = page.getByTestId('werkplek-client-select')
			await select.locator('input').first().click()
			await select.locator('input').first().fill(name)
			await page.getByRole('option', { name }).first().click()

			await expect(overview.getByText(requestTitle).first()).toBeVisible({
				timeout: 30_000,
			})
		} finally {
			for (const path of created) {
				await api(page, 'DELETE', `${OBJECTS}/${path}`)
			}
		}
	})
})
