/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Verzoeksjablonen on the admin page (board PqAdmin, Algemeen) and the
 * Sjabloon select on New request (board PqNewRequest; request-templates-admin):
 * a template is an OpenRegister record template of pipelinq's ticket, listed
 * with the board's columns, offered on New request, where it fills what the
 * agent did not change. Templates the run makes are removed afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { gotoAppRoute } from '../helpers/pipelinq.ts'

const TEMPLATES = '/index.php/apps/openregister/api/record-templates'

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

const stamp = Date.now()
const made: string[] = []

/** Keep a public ticket template through OpenRegister, as the section does. */
async function keepTemplate(
	page: Page,
	name: string,
	values: Record<string, string>,
): Promise<string> {
	const res = await api(page, 'POST', TEMPLATES, {
		name,
		register: 'pipelinq',
		schema: 'ticket',
		isPublic: true,
		values,
	})
	expect(res.status, res.text).toBeLessThan(300)
	const id = String(res.json?.uuid || res.json?.id || '')
	made.push(id)
	return id
}

test.afterAll(async ({ browser }) => {
	const page = await browser.newPage()
	await gotoAppRoute(page, '/')
	for (const id of made) {
		await api(page, 'DELETE', `${TEMPLATES}/${id}`)
	}
	await page.close()
})

// @e2e request-management::admin-adds-a-request-template
test('a request template added on the admin page is listed in the board columns', async ({
	page,
}) => {
	const name = `Melding openbare ruimte ${stamp}`
	await page.goto('/settings/admin/pipelinq')
	const section = page.locator('.request-templates')
	await expect(section).toBeVisible({ timeout: 20000 })
	await page.getByTestId('request-template-name').fill(name)
	await page.getByTestId('request-template-title').fill('Melding: {locatie}')
	await page.getByTestId('request-template-submit').click()
	const row = section.locator('tbody tr', { hasText: name })
	await expect(row).toBeVisible({ timeout: 20000 })
	await expect(row).toContainText('Melding: {locatie}')

	const list = await api(
		page,
		'GET',
		`${TEMPLATES}?register=pipelinq&schema=ticket`,
	)
	const kept = (list.json?.results ?? []).find(
		(template: any) => template.name === name,
	)
	expect(kept).toMatchObject({
		register: 'pipelinq',
		schema: 'ticket',
		isPublic: true,
		values: { title: 'Melding: {locatie}' },
	})
	made.push(String(kept.uuid || kept.id))
})

// @e2e request-management::admin-deletes-a-request-template
test('deleting a request template asks first', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const name = `Klacht over dienstverlening ${stamp}`
	await keepTemplate(page, name, {
		title: 'Klacht: {onderwerp}',
		priority: 'high',
	})

	await page.goto('/settings/admin/pipelinq')
	const row = page.locator('.request-templates tbody tr', { hasText: name })
	await expect(row).toBeVisible({ timeout: 20000 })
	// The settings page sets white-space: nowrap and this table has five
	// columns in a half-width card: it must still wrap inside the card so
	// Edit and Delete stay on it.
	const overflow = await page.locator('.request-templates').evaluate((el) => {
		const table = el.querySelector('table')
		return table?.parentElement
			? table.scrollWidth - table.parentElement.clientWidth
			: 0
	})
	expect(overflow).toBeLessThanOrEqual(1)
	await row.getByRole('button', { name: /Delete|Verwijderen/ }).click()
	await expect(
		page.locator('.request-templates .admin-delete-confirm'),
	).toContainText(name)
	await page.getByTestId('request-template-confirm-delete').click()
	await expect(row).toHaveCount(0)
})

// @e2e request-management::agent-starts-a-report-from-a-template
test('New request fills the template and says what it filled', async ({ page }) => {
	await gotoAppRoute(page, '/')
	const name = `Melding ${stamp}`
	await keepTemplate(page, name, { title: 'Melding: {locatie}', priority: 'high' })

	await gotoAppRoute(page, '/tickets')
	await page.getByRole('button', { name: /New request|Nieuw verzoek/ }).click()
	const picker = page.getByTestId('request-form-template')
	await expect(picker).toBeVisible({ timeout: 20000 })
	await picker.locator('input').fill(name)
	// NcSelect splits a long label over two spans for its middle ellipsis, so
	// the option's accessible name is not the template name; its title is.
	await page
		.getByRole('option')
		.filter({ has: page.locator(`[title="${name}"]`) })
		.click()
	await expect(page.getByTestId('request-form-template-hint')).toContainText(
		/locatie/,
	)
	await expect(
		page
			.getByTestId('request-create-dialog')
			.getByLabel(/^(Subject|Onderwerp)/)
			.first(),
	).toHaveValue('Melding: {locatie}')
})
