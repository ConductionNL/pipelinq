/*!
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An install without a telephony platform shows no incoming-call card.
 *
 * WHY THIS FILE EXISTS. The card is mounted in the app shell, so it is on
 * every page of every install, and almost no install has telephony. The unit
 * tests prove the card stays silent when the endpoint says "not enabled", and
 * does not ask when the page says no screen pop can be on. Only a browser
 * proves the page carries that, the endpoint is routed and answers a
 * signed-in agent, and the shell with the card in it still renders.
 *
 * THE FAILURE THIS GUARDS is a card that breaks or nags the installs that have
 * no telephony: a 404 or 500 on every page load, or a card with no call in it.
 *
 * Covers, from openspec/changes/archive/2026-11-28-screen-pop-incoming-call:
 *   REQ-CTI-012 "An install without telephony shows no card"
 */

import { expect, test } from '@playwright/test'
import { APP_LOAD_BUDGET_MS, openApp } from './helpers/pipelinq.ts'

test.describe('incoming-call card without telephony', () => {
	test.setTimeout(APP_LOAD_BUDGET_MS + 30_000)

	// @e2e cti-screenpop-adapter::an-install-without-telephony-shows-no-card
	test('no card shows without a call, and without telephony the endpoint says off', async ({
		page,
	}) => {
		const asked: number[] = []
		page.on('response', (response) => {
			if (response.url().includes('/api/cti/incoming-call')) {
				asked.push(response.status())
			}
		})

		await openApp(page)

		// The page says as it loads whether a screen pop can be on. When it
		// cannot, the card does not ask; when it can, it asks once.
		const settings = await page.evaluate(() => {
			const element = document.getElementById(
				'initial-state-pipelinq-settings',
			)
			return element
				? JSON.parse(atob(element.getAttribute('value') || ''))
				: null
		})
		expect(typeof settings?.screenPopPossible).toBe('boolean')
		if (settings.screenPopPossible === false) {
			await page.waitForTimeout(2_000)
			expect(
				asked,
				'the card asked although the page said no screen pop',
			).toEqual([])
		} else {
			await expect
				.poll(() => asked.length, { timeout: 15_000 })
				.toBeGreaterThan(0)
			expect(asked).toEqual([200])
		}
		await expect(page.locator('[data-testid="incoming-call-card"]')).toHaveCount(
			0,
		)

		const answer = await page.evaluate(async () => {
			const response = await fetch(
				'/index.php/apps/pipelinq/api/cti/incoming-call',
				{
					headers: {
						requesttoken: (
							window as unknown as { OC: { requestToken: string } }
						).OC.requestToken,
					},
				},
			)
			return { status: response.status, body: await response.json() }
		})
		expect(answer.status).toBe(200)
		// An example-set install configures a telephony adapter (Zuiddrecht's
		// admin integrations), so `enabled` follows the instance. What holds
		// on every install: no call means no card, and an install without
		// telephony answers exactly "off".
		expect(answer.body.call).toBeNull()
		if (answer.body.enabled === false) {
			expect(answer.body).toEqual({ enabled: false, delayMs: 0, call: null })
		}
	})
})
