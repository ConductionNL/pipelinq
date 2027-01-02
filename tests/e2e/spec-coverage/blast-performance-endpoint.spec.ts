/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage for the blast-performance-endpoint change
 * (pipelinq#7113): GET /api/blasts/performance answers the Blast performance
 * page in one read.
 *
 * The endpoint has no page of its own yet (the page moves onto it in
 * pipelinq#6988), so these tests call it from inside the signed-in page, as
 * marketing-campaign-attribution.spec.ts does, against blasts they mint
 * through OpenRegister.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { chiSquarePValue } from '../../../src/services/abTest.js'
import { dismissSupportDialog, dismissWalkthrough } from '../helpers/pipelinq.ts'

const APP = '/index.php/apps/pipelinq'
const OR = '/index.php/apps/openregister/api/objects/pipelinq'

/** One authenticated JSON call issued from inside the logged-in page. */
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
				/* non-JSON */
			}
			return { status: res.status, json, text: text.slice(0, 400) }
		},
		{ method, path, body },
	)
}

/** Read the id off an OpenRegister object or a pipelinq API row. */
function idOf(row: any): string {
	return String(row?.id || row?.['@self']?.id || row?.uuid || '')
}

/** Land on the app so `OC.requestToken` exists for the fetch helper. */
async function landOnApp(page: Page): Promise<void> {
	await page.goto('/apps/pipelinq')
	await expect(page.locator('#content-vue')).toBeVisible({ timeout: 15000 })
	await dismissWalkthrough(page)
	await dismissSupportDialog(page)
}

/** The seeded Segment and CampaignTemplate a Blast has to point at. */
async function seededFks(page: Page): Promise<{ segmentId: string; templateId: string }> {
	const segments = await api(page, 'GET', `${APP}/api/segments`)
	expect(segments.status, segments.text).toBe(200)
	const segmentId = idOf((segments.json?.data ?? segments.json ?? [])[0])
	expect(segmentId, 'a seeded Segment id is required to mint a Blast').toBeTruthy()

	const templates = await api(page, 'GET', `${APP}/api/templates`)
	expect(templates.status, templates.text).toBe(200)
	const rows: any[] = templates.json?.data ?? templates.json ?? []
	const templateId = idOf(rows.find((t: any) => t.channel === 'email') ?? rows[0])
	expect(templateId, 'a seeded CampaignTemplate id is required to mint a Blast').toBeTruthy()

	return { segmentId, templateId }
}

/** Mint a sent blast through OpenRegister and return its id. */
async function mintBlast(page: Page, fields: Record<string, unknown>): Promise<string> {
	const { segmentId, templateId } = await seededFks(page)
	const blast = await api(page, 'POST', `${OR}/blast`, {
		segmentId,
		templateId,
		channel: 'email',
		status: 'sent',
		...fields,
	})
	expect(blast.status, blast.text).toBeLessThan(300)
	const id = idOf(blast.json)
	expect(id, 'the minted blast must have an id').toBeTruthy()
	return id
}

test.describe('Blast performance in one read', () => {
	// @e2e marketing-campaign-attribution::the-overview-answers-the-blasts-of-the-period
	// @e2e marketing-campaign-attribution::the-server-p-value-equals-the-browsers
	test('the overview answers the A/B pair of the period with the browser p-value', async ({ page }) => {
		await landOnApp(page)
		const stamp = Date.now()
		const sentAt = '2026-03-10T10:00:00Z'
		const a = await mintBlast(page, {
			name: `Perf A ${stamp}`,
			sentAt,
			totals: { sent: 1000, delivered: 1000, opened: 300, clicked: 50 },
		})
		const b = await mintBlast(page, {
			name: `Perf B ${stamp}`,
			sentAt,
			abVariantOf: a,
			totals: { sent: 1000, delivered: 1000, opened: 310, clicked: 80 },
		})
		const outside = await mintBlast(page, {
			name: `Perf outside ${stamp}`,
			sentAt: '2026-02-01T10:00:00Z',
			totals: { delivered: 10 },
		})

		const res = await api(page, 'GET', `${APP}/api/blasts/performance?from=2026-03-10&to=2026-03-10`)
		expect(res.status, res.text).toBe(200)

		const ids = (res.json?.overview ?? []).map((row: any) => row.id)
		expect(ids).toContain(a)
		expect(ids).toContain(b)
		expect(ids).not.toContain(outside)
		const rowB = res.json.overview.find((row: any) => row.id === b)
		expect(rowB.clickRate).toBeCloseTo(0.08, 10)
		expect(rowB.openRate).toBeCloseTo(0.31, 10)

		const pair = (res.json?.abTests ?? []).find((row: any) => row.variantA?.id === a)
		expect(pair, 'the A/B pair is answered').toBeTruthy()
		expect(pair.variantB.id).toBe(b)
		expect(pair.higherVariant).toBe('b')
		expect(pair.final).toBe(true)
		expect(pair.pValue).toBeCloseTo(chiSquarePValue(50, 1000, 80, 1000) as number, 12)

		expect(res.json?.attribution).toHaveProperty('dealCount')
		expect(res.json?.attribution).toHaveProperty('currency')
	})

	// @e2e marketing-campaign-attribution::a-blast-the-caller-cannot-read-is-not-counted
	test('a caller without a session is refused and counts no blast', async ({ playwright, baseURL }) => {
		const anonymous = await playwright.request.newContext({ baseURL, storageState: { cookies: [], origins: [] } })
		const res = await anonymous.get(`${APP}/api/blasts/performance`, {
			headers: { 'OCS-APIREQUEST': 'true' },
		})
		expect(res.status()).toBe(401)
		expect(await res.text()).not.toContain('overview')
		await anonymous.dispose()
	})
})
