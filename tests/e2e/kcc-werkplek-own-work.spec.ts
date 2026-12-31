/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Customer Support werkplek shows the signed-in agent's own work only.
 *
 * Covers, from openspec/specs/kcc-werkplek:
 *   "The werkplek shows the agent's own work only"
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

test.describe('the Customer Support werkplek, own work only', () => {
	test.setTimeout(120_000)

	// @e2e kcc-werkplek::the-werkplek-shows-the-agent-s-own-work-only
	test("lists the agent's own requests and tasks, not those of a colleague or unassigned ones", async ({
		page,
	}) => {
		await gotoAppRoute(page, '/werkplek')
		const created: string[] = []
		const mine = `Own request ${STAMP}`
		const theirs = `Colleague request ${STAMP}`
		const nobody = `Unassigned request ${STAMP}`
		const myTask = `Own task ${STAMP}`
		const theirTask = `Colleague task ${STAMP}`
		const nobodyTask = `Unassigned task ${STAMP}`

		try {
			for (const [title, assignee] of [
				[mine, 'admin'],
				[theirs, 'e2ecolleague'],
				[nobody, undefined],
			] as const) {
				const res = await create(page, 'ticket', {
					title,
					ticketType: 'request',
					status: 'new',
					channel: 'telefoon',
					...(assignee ? { assignee } : {}),
				})
				expect(
					res.status,
					JSON.stringify(res.body).slice(0, 300),
				).toBeLessThan(300)
				created.push(`ticket/${idOf(res.body)}`)
			}
			for (const [subject, assigneeUserId] of [
				[myTask, 'admin'],
				[theirTask, 'e2ecolleague'],
				[nobodyTask, undefined],
			] as const) {
				const res = await create(page, 'crmTask', {
					subject,
					type: 'followUpTask',
					status: 'open',
					...(assigneeUserId ? { assigneeUserId } : {}),
				})
				expect(
					res.status,
					JSON.stringify(res.body).slice(0, 300),
				).toBeLessThan(300)
				created.push(`crmTask/${idOf(res.body)}`)
			}

			await page.reload()
			const content = page.locator('#content-vue')
			await expect(content.getByText(mine).first()).toBeVisible({
				timeout: 30_000,
			})
			await expect(content.getByText(myTask).first()).toBeVisible({
				timeout: 30_000,
			})
			for (const other of [theirs, nobody, theirTask, nobodyTask]) {
				await expect(content.getByText(other)).toHaveCount(0)
			}
		} finally {
			for (const path of created) {
				await api(page, 'DELETE', `${OBJECTS}/${path}`)
			}
		}
	})
})
