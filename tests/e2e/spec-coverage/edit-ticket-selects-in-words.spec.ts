/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Edit ticket picks Categorie, Benodigde vaardigheid and Fase by their words
 * (board PqEditTicket; edit-ticket-selects-in-words). The category, skill,
 * pipeline and tickets the run makes are removed afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const OR = '/index.php/apps/openregister/api/objects/pipelinq'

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

const stamp = Date.now()
const made: Array<[string, string]> = []

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await gotoAppRoute(page, '/')
	for (const [schema, id] of made) {
		await api(page, 'DELETE', `${OR}/${schema}/${id}`)
	}
	await page.close()
})

/** Make one object and remember it for the clean-up. */
async function make(
	page: Page,
	schema: string,
	body: Record<string, unknown>,
): Promise<string> {
	const res = await api(page, 'POST', `${OR}/${schema}`, body)
	expect(res.status, res.text).toBeLessThan(300)
	const id = idOf(res.json)
	made.push([schema, id])
	return id
}

/**
 * Serve the app pages on the simple structure, the default a customer gets
 * (board PqEditTicket is drawn on it). ci-seed puts the instance on the full
 * structure, whose ticket page keeps the generic schema form, so the run
 * rewrites the served initial state instead of changing the setting, the way
 * simple-structure-menu.spec.ts does.
 */
async function onSimpleStructure(page: Page): Promise<void> {
	await page.route(/\/apps\/pipelinq(\/|$)/, async (route) => {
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

/** Open Edit ticket on a ticket's page. */
async function openEdit(page: Page, ticketId: string): Promise<void> {
	await onSimpleStructure(page)
	await gotoAppRoute(page, `/tickets/${ticketId}`)
	await page
		.getByRole('button', { name: /^(Edit|Bewerken)$/ })
		.first()
		.click()
	await expect(page.getByRole('dialog')).toBeVisible({ timeout: 20000 })
}

// @e2e request-management::agent-changes-a-tickets-category-by-name
test('Edit ticket picks the category by name and stores its key', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const key = `vergunningen-${stamp}`
	const name = `Vergunningen ${stamp}`
	await make(page, 'ticketCategory', { key, name, active: true })
	const ticketId = await make(page, 'ticket', {
		title: `Straatfeest ${stamp}`,
		ticketType: 'request',
		status: 'new',
	})

	await openEdit(page, ticketId)
	const category = page
		.getByRole('dialog')
		.getByRole('combobox', { name: /^(Category|Categorie)/ })
	await category.fill(name)
	// NcSelect splits a long label over two spans for its middle ellipsis, so
	// the option's accessible name is not the category name; its title is.
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	await page
		.getByRole('dialog')
		.getByRole('button', {
			name: /^(Save|Opslaan|Save changes|Wijzigingen opslaan)$/,
		})
		.click()

	await expect
		.poll(
			async () =>
				(await api(page, 'GET', `${OR}/ticket/${ticketId}`)).json?.category,
			{ timeout: 20000 },
		)
		.toBe(key)
})

// @e2e request-management::agent-picks-the-required-skill
test('Edit ticket offers the active skills by title', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const title = `Evenementen en vergunningen ${stamp}`
	await make(page, 'skill', { title, isActive: true })
	const ticketId = await make(page, 'ticket', {
		title: `Vaardigheid ${stamp}`,
		ticketType: 'request',
		status: 'new',
	})

	await openEdit(page, ticketId)
	const skill = page
		.getByRole('dialog')
		.getByRole('combobox', { name: /^(Required skill|Benodigde vaardigheid)/ })
	await skill.fill(title)
	await expect(
		page.getByRole('option').filter({ has: page.locator(`[title="${title}"]`) }),
	).toBeVisible()
})

// @e2e request-management::agent-moves-a-ticket-to-another-stage-of-its-pipeline
test("Edit ticket picks the stage from the ticket's pipeline and stores its order", async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const pipelineId = await make(page, 'pipeline', {
		title: `Vergunningen ${stamp}`,
		propertyMappings: [{ schemaSlug: 'request', columnProperty: 'stage' }],
		stages: [
			{ name: `Nieuw ${stamp}`, order: 1 },
			{ name: `In behandeling ${stamp}`, order: 2 },
			{ name: `Afgerond ${stamp}`, order: 3, isClosed: true },
		],
	})
	const ticketId = await make(page, 'ticket', {
		title: `Fase ${stamp}`,
		ticketType: 'request',
		status: 'new',
		pipeline: pipelineId,
		stage: `Nieuw ${stamp}`,
		stageOrder: 1,
	})

	await openEdit(page, ticketId)
	const stage = page
		.getByRole('dialog')
		.getByRole('combobox', { name: /^(Stage|Fase)/ })
	await stage.click()
	const offered = page.getByRole('option')
	await expect(
		offered.filter({ has: page.locator(`[title="Afgerond ${stamp}"]`) }),
	).toBeVisible()
	await offered
		.filter({ has: page.locator(`[title="In behandeling ${stamp}"]`) })
		.click()
	await page
		.getByRole('dialog')
		.getByRole('button', {
			name: /^(Save|Opslaan|Save changes|Wijzigingen opslaan)$/,
		})
		.click()

	await expect
		.poll(
			async () => {
				const row = (await api(page, 'GET', `${OR}/ticket/${ticketId}`)).json
				return `${row?.stage}|${row?.stageOrder}`
			},
			{ timeout: 20000 },
		)
		.toBe(`In behandeling ${stamp}|2`)
})
