/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * New request names the term the chosen kind gets (board PqNewRequest;
 * request-term-note): the note says what GET /api/sla/term answers for a
 * request, and the general sentence for a kind without a policy term. It
 * makes no data: the instance's own SLA policies decide the term.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const TERM = '/index.php/apps/pipelinq/api/sla/term'
const GENERAL =
	/deadline follows from the kind of ticket|termijn volgt uit de soort ticket/i

/** One JSON call issued from inside the logged-in page. */
async function api(
	page: Page,
	method: string,
	path: string,
	body?: unknown,
): Promise<{ status: number; json: any; text: string }> {
	return await page.evaluate(
		async ({ method, path, body }) => {
			const res = await fetch(path, {
				method,
				headers: {
					'Content-Type': 'application/json',
					requesttoken: (window as any).OC?.requestToken || '',
					'OCS-APIREQUEST': 'true',
				},
				body: body === undefined ? undefined : JSON.stringify(body),
			})
			const text = await res.text()
			let json: any = null
			try {
				json = text ? JSON.parse(text) : null
			} catch {
				/* not JSON */
			}
			return { status: res.status, json, text: text.slice(0, 600) }
		},
		{ method, path, body },
	)
}

/** Open New request from the tickets list. */
async function openNewRequest(page: Page): Promise<void> {
	await gotoAppRoute(page, '/tickets')
	await page.getByRole('button', { name: /New request|Nieuw verzoek/ }).click()
	await expect(page.getByTestId('request-create-dialog')).toBeVisible({
		timeout: 20000,
	})
}

// @e2e sla-engine-and-escalation::new-request-names-a-requests-term
test('New request names the term the SLA policy gives a request', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const answer = await api(page, 'GET', `${TERM}?type=request`)
	expect(answer.status, answer.text).toBe(200)

	await openNewRequest(page)
	const note = page.getByTestId('request-form-term')
	if (answer.json?.term) {
		await expect(note).toContainText(
			/working day|werkdag|day|dag|hour|uur|week/i,
		)
		await expect(note).toContainText(/so by|dus uiterlijk/i)
	} else {
		await expect(note).toContainText(GENERAL)
	}
})

// @e2e sla-engine-and-escalation::a-kind-without-a-policy-term
test('a complaint keeps the general sentence', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const answer = await api(page, 'GET', `${TERM}?type=complaint`)
	expect(answer.json).toEqual({ term: null })

	const request = await api(page, 'GET', `${TERM}?type=request`)
	await openNewRequest(page)
	if (request.json?.term) {
		// Request is the default kind: its term shows first, so the switch below is seen.
		await expect(page.getByTestId('request-form-term')).toContainText(
			/so by|dus uiterlijk/i,
		)
	}
	// The option's label text starts with a space after its icon, so match the
	// radio by its accessible name rather than an anchored text regex.
	await page
		.getByTestId('request-form-type')
		.getByRole('radio', { name: /^(Complaint|Klacht)$/ })
		.check({ force: true })
	await expect(page.getByTestId('request-form-term')).toContainText(GENERAL)
})
