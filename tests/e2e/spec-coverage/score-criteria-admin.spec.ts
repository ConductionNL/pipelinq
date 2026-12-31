/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scorecriteria on the admin page (board PqAdmin, Leadbeheer;
 * score-criteria-admin): the defaults are the board, too many points are
 * refused, and a saved set becomes the lead's score. The set in force before
 * the run is put back afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const CRITERIA = '/index.php/apps/pipelinq/api/settings/lead-score'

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

/** Read the id off an OpenRegister object. */
function idOf(row: any): string {
	return String(row?.id || row?.['@self']?.id || row?.uuid || '')
}

/** The set in force before the run, put back afterwards. */
let before: any = null
const created: string[] = []

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await gotoAppRoute(page, '/')
	if (before) {
		await api(page, 'PUT', CRITERIA, before)
	}
	for (const id of created) {
		await api(page, 'DELETE', `${OR}/lead/${id}`)
	}
	await page.close()
})

// @e2e lead-management::the-defaults-are-the-board
test('Scorecriteria shows seven criteria and how many are on', async ({ page }) => {
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.score-criteria')
	await expect(section).toBeVisible({ timeout: 20000 })
	await expect(section.locator('tbody tr')).toHaveCount(7)
	await expect(page.getByTestId('score-criteria-count')).toContainText(
		/of 7 on|van 7 aan/,
	)
	// NcTextField passes its attributes on to the <input>, so the testid can
	// sit on the input itself or on a wrapper around it.
	for (const id of ['score-criteria-threshold', 'score-criteria-qualified']) {
		await expect(
			page.locator(`input[data-testid="${id}"], [data-testid="${id}"] input`),
		).toBeVisible()
	}
})

// @e2e lead-management::too-many-points-are-refused
test('more than 100 points together are refused', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const current = await api(page, 'GET', CRITERIA)
	expect(current.status, current.text).toBe(200)
	const set = current.json
	for (const c of set.criteria) {
		c.enabled = true
		c.points = 20
	}
	const res = await api(page, 'PUT', CRITERIA, set)
	expect(res.status, res.text).toBe(400)
	expect(res.json?.error).toBe(
		'The criteria that are on add more than 100 points together.',
	)
})

// @e2e lead-management::the-admin-raises-the-large-value
// @e2e lead-management::a-qualified-lead
test('a saved set becomes the lead score and the explanation', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const current = await api(page, 'GET', CRITERIA)
	expect(current.status, current.text).toBe(200)
	before = current.json

	const pipeline = idOf(
		(await api(page, 'GET', `${OR}/pipeline?_limit=1`)).json?.results?.[0],
	)
	const title = `Score criteria ${Date.now()}`
	const made = await api(page, 'POST', `${OR}/lead`, {
		title,
		pipeline,
		status: 'open',
		value: 12000,
	})
	expect(made.status, made.text).toBeLessThan(300)
	const id = idOf(made.json)
	created.push(id)

	const set = {
		criteria: before.criteria.map((c: any) => ({
			...c,
			enabled: c.id === 'value' || c.id === 'largeValue',
			points: c.id === 'largeValue' ? 30 : c.points,
		})),
		valueThreshold: 10000,
		qualifiedFrom: 40,
	}
	const saved = await api(page, 'PUT', CRITERIA, set)
	expect(saved.status, saved.text).toBe(200)

	// Saving the lead recalculates it, whether or not the queue ran yet.
	await api(page, 'PUT', `${OR}/lead/${id}`, { ...made.json, value: 12000 })
	const read = await api(page, 'GET', `${OR}/lead/${id}`)
	expect(read.json?.qualificationScore).toBe(40)

	await gotoAppRoute(page, `/leads?pipeline=${pipeline}`)
	const row = page.locator('tr', { hasText: title })
	await expect(row).toBeVisible({ timeout: 20000 })
	await row.getByRole('button', { name: /Score 40/ }).click()
	const panel = page.locator('.lead-score-explanation')
	await expect(panel).toContainText('Value above the threshold')
	await expect(panel.locator('.lead-score-explanation__qualified')).toBeVisible()
})
