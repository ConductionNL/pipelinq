/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mobile timer writes down hours on a phone, also without a connection.
 *
 * WHY THIS FILE EXISTS. The unit tests prove the page wires CnTimeCapture to
 * the offline queue `pipelinq-time`. Only a browser proves the page fits a
 * 375 px phone with touch-sized buttons, that a capture made offline waits in
 * IndexedDB and says so, and that it reaches OpenRegister's time-tracker leaf
 * exactly once when the connection returns.
 *
 * THE FAILURE THIS GUARDS is hours lost or booked twice: a capture that
 * vanishes offline, a queue that never flushes, or a flush that writes a
 * second TimeManager entry for the same capture.
 *
 * Needs OpenRegister's POST .../time-tracker/time (openregister#11454) and
 * TimeManager on the instance; without them the flush answers 404 and the
 * test fails, it does not skip.
 *
 * Covers, from openspec/changes/archive/2026-11-30-time-entry-mobile-offline (task 3.1):
 *   REQ-002 "Pending entries are visible", "Offline buffer + sync queue wrap the leaf capture action"
 *   REQ-003 "Responsive, installable mobile timer"
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-3.1
 */

import type { APIRequestContext, Request } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'
import { APP_LOAD_BUDGET_MS, gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const CLIENTS = '/index.php/apps/openregister/api/objects/pipelinq/client'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const CAPTURE_PATH = /\/objects\/pipelinq\/client\/[^/]+\/time-tracker\/time$/

test.describe('mobile timer at 375 px, offline and back', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(APP_LOAD_BUDGET_MS + 120_000)
	test.use({ viewport: { width: 375, height: 812 } })

	let api: APIRequestContext
	const clientName = `E2E-TIMER-${RUN}`
	let clientId = ''

	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const made = await api.post(CLIENTS, {
			data: {
				name: clientName,
				type: 'organization',
				contactsUid: `e2e-timer-${RUN}`,
			},
		})
		expect(
			made.ok(),
			`seeding the client: ${made.status()} ${(await made.text()).slice(0, 300)}`,
		).toBeTruthy()
		const body = await made.json()
		clientId = String(body.id ?? body['@self']?.id ?? body.uuid)

		// The leaf books onto a task under the object's linked TimeManager
		// client and answers 409 without one (coordinator decision 29 Nov,
		// option a). Link one the way the client's Time tab does.
		const linked = await api.post(`${CLIENTS}/${clientId}/time-tracker/new`, {
			data: { name: clientName },
		})
		expect(
			linked.ok(),
			`linking a TimeManager client: ${linked.status()} ${(await linked.text()).slice(0, 300)}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		if (clientId !== '') {
			await api.delete(`${CLIENTS}/${clientId}`)
		}
		await api.dispose()
	})

	// @e2e time-entry-mobile::responsive-installable-mobile-timer
	test('fits a phone: no horizontal scroll, Start and Stop at least 48 px, a home screen manifest', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/timer')
		await expect(page.getByTestId('mobile-timer')).toBeVisible()

		const overflow = await page.evaluate(
			() =>
				document.documentElement.scrollWidth
				- document.documentElement.clientWidth,
		)
		expect(overflow, 'the page scrolls sideways at 375 px').toBeLessThanOrEqual(
			0,
		)

		for (const id of ['cn-time-capture-start', 'cn-time-capture-stop']) {
			const box = await page.getByTestId(id).boundingBox()
			expect(box, `${id} is not on the page`).not.toBeNull()
			expect(box!.width, `${id} width`).toBeGreaterThanOrEqual(48)
			expect(box!.height, `${id} height`).toBeGreaterThanOrEqual(48)
		}

		// A browser reads only the FIRST manifest link; Nextcloud's theming app
		// puts its own there, so the timer must be the one in that place.
		const manifestHref = await page
			.locator('link[rel="manifest"]')
			.first()
			.getAttribute('href')
		expect(manifestHref, 'the page links no web app manifest').toBeTruthy()
		const manifest = await page.request.get(
			new URL(manifestHref!, BASE_URL).toString(),
		)
		expect(manifest.ok()).toBeTruthy()
		const body = JSON.parse(await manifest.text())
		expect(body.display).toBe('standalone')
		expect(String(body.start_url)).toContain('/timer')
	})

	// @e2e time-entry-mobile::pending-entries-are-visible
	// @e2e time-entry-mobile::offline-buffer-sync-queue-wrap-the-leaf-capture-action
	test('a capture made offline waits, then reaches the leaf once', async ({
		page,
		context,
	}) => {
		const posts: Request[] = []
		page.on('request', (req) => {
			if (
				req.method() === 'POST'
				&& CAPTURE_PATH.test(new URL(req.url()).pathname)
			) {
				posts.push(req)
			}
		})

		await gotoAppRoute(page, '/timer')
		const target = page.getByTestId('mobile-timer-target')
		await target.locator('input').first().fill(clientName)
		await page.getByRole('option', { name: clientName }).first().click()

		await context.setOffline(true)
		await page.getByTestId('cn-time-capture-start').click()
		await page.waitForTimeout(1500)
		await page.getByTestId('cn-time-capture-stop').click()

		const pending = page.getByTestId('cn-time-capture-pending')
		await expect(pending).toBeVisible({ timeout: 15_000 })
		await expect(pending).toContainText('1')

		const flushed = page.waitForResponse(
			(res) =>
				res.request().method() === 'POST'
				&& CAPTURE_PATH.test(new URL(res.url()).pathname),
			{ timeout: 30_000 },
		)
		await context.setOffline(false)
		const answer = await flushed
		expect(
			answer.status(),
			`the leaf answered ${answer.status()}: ${(await answer.text()).slice(0, 300)}`,
		).toBeLessThan(300)
		await expect(pending).toHaveCount(0, { timeout: 15_000 })

		const sent = posts.filter((req) => req.failure() === null)
		const keys = new Set(sent.map((req) => req.headers()['idempotency-key']))
		expect(keys.size, 'the flush used more than one idempotency key').toBe(1)
		const key = [...keys][0]
		expect(key, 'the flush carried no Idempotency-Key').toBeTruthy()
		const first = await answer.json()

		// A second flush must not write a second entry: nothing is left to send,
		// and replaying the same capture under its key answers the same entry.
		const before = posts.length
		await page.evaluate(() => window.dispatchEvent(new Event('online')))
		await page.waitForTimeout(2000)
		expect(posts.length, 'a second flush posted again').toBe(before)

		const replay = await page.evaluate(
			async ({ url, body, idempotencyKey }) => {
				const response = await fetch(url, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'Idempotency-Key': idempotencyKey,
						requesttoken: (
							window as unknown as { OC: { requestToken: string } }
						).OC.requestToken,
					},
					body,
				})
				return { status: response.status, body: await response.json() }
			},
			{
				url: answer.url(),
				body: answer.request().postData() ?? '{}',
				idempotencyKey: String(key),
			},
		)
		expect(replay.status).toBeLessThan(300)
		expect(replay.body).toEqual(first)

		// The leaf holds exactly one time entry for the capture.
		const listed = await api.get(`${CLIENTS}/${clientId}/time-tracker`)
		expect(listed.ok(), `listing the leaf: ${listed.status()}`).toBeTruthy()
		const entries = ((await listed.json()).results ?? []).filter(
			(row: { kind?: string }) => row.kind === 'time',
		)
		expect(
			entries,
			'the leaf does not hold exactly one time entry',
		).toHaveLength(1)
	})
})
