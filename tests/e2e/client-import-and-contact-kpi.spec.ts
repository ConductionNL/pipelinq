/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Clients imported from a CSV file through the client list, and the open-deals
 * KPI on a contact person's page.
 *
 *   @e2e client-management::import-clients-from-csv
 *   @e2e client-management::an-account-manager-opens-a-contact
 *
 * The CSV is written by the test and uploaded through the Import dialog; the
 * client, contact and deal for the KPI are made through OpenRegister's object
 * API. Everything is removed afterwards.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import fs from 'fs'
import os from 'os'
import path from 'path'
import { resolveBaseUrl } from './base-url.ts'
import { gotoAppRoute } from './helpers/pipelinq.ts'

const BASE_URL = resolveBaseUrl()
const RUN = Date.now().toString(36)
const OR = '/index.php/apps/openregister/api/objects/pipelinq'
const ADMIN = {
	username: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	password: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
const made: Array<{ schema: string; id: string }> = []

/**
 * Create one object and remember it for the clean-up.
 *
 * @param schema The pipelinq schema slug.
 * @param data The object.
 * @return The new object's id.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const response = await api.post(`${OR}/${schema}`, { data })
	expect(
		response.ok(),
		`creating a ${schema}: ${response.status()} ${(await response.text()).slice(0, 300)}`,
	).toBeTruthy()
	const body = await response.json()
	const id = String(body.id ?? body['@self']?.id)
	made.push({ schema, id })
	return id
}

/**
 * The clients whose e-mail address ends in this run's import domain.
 *
 * @param domain The domain.
 * @return The clients.
 */
async function imported(domain: string): Promise<Array<Record<string, unknown>>> {
	const response = await api.get(`${OR}/client`, {
		params: { _search: domain, _limit: '50' },
	})
	expect(response.ok()).toBeTruthy()
	return (
		((await response.json()).results ?? []) as Array<Record<string, unknown>>
	).filter((row) => String(row.email ?? '').endsWith(`@${domain}`))
}

test.describe('client import and the contact page KPI', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
	})

	test.afterAll(async () => {
		for (const row of await imported(`import-${RUN}.example`)) {
			await api.delete(`${OR}/client/${String(row.id)}`)
		}
		for (const { schema, id } of made.reverse()) {
			await api.delete(`${OR}/${schema}/${id}`)
		}
		await api.dispose()
	})

	test('a CSV of five clients is imported, reported as five created, and stored with its fields', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const domain = `import-${RUN}.example`
		const people = [
			['Gemeente Import Een', 'organization', '0301000001'],
			['Gemeente Import Twee', 'organization', '0301000002'],
			['Jan Import', 'person', '0601000003'],
			['Petra Import', 'person', '0601000004'],
			['Acme Import B.V.', 'organization', '0201000005'],
		].map(([name, type, phone], i) => ({
			name: `${RUN} ${name}`,
			type,
			phone,
			email: `client${i}@${domain}`,
			contactsUid: `e2e-imp-${RUN}-${i}`,
		}))
		const file = path.join(os.tmpdir(), `clients-${RUN}.csv`)
		fs.writeFileSync(
			file,
			[
				'name,type,email,phone,contactsUid',
				...people.map((p) =>
					[p.name, p.type, p.email, p.phone, p.contactsUid].join(','),
				),
			].join('\n') + '\n',
		)

		await gotoAppRoute(page, '/clients')
		await expect(
			page.locator('#content-vue table tbody tr').first(),
		).toBeVisible({ timeout: 60_000 })
		await page
			.locator('#content-vue')
			.getByRole('button', { name: 'Actions', exact: true })
			.first()
			.click()
		await page.getByRole('menuitem', { name: 'Import' }).click()
		const dialog = page.getByRole('dialog', { name: 'Import data' })
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await dialog.locator('input[type=file]').setInputFiles(file)
		await expect(dialog.getByText(/5 rows · 5 columns/)).toBeVisible({
			timeout: 15_000,
		})
		await dialog.getByRole('button', { name: 'Import', exact: true }).click()

		// The summary reports found, created, updated, unchanged and errors.
		await expect(
			dialog.getByRole('heading', { name: 'Import summary' }),
		).toBeVisible({ timeout: 60_000 })
		const summary = dialog.getByRole('row').filter({ hasText: 'Worksheet' })
		await expect(summary.getByRole('cell')).toHaveText([
			'Worksheet',
			'5',
			'5',
			'0',
			'0',
			'0',
		])
		fs.rmSync(file, { force: true })

		await expect
			.poll(async () => (await imported(domain)).length, { timeout: 30_000 })
			.toBe(5)
		const rows = await imported(domain)
		for (const person of people) {
			const row = rows.find((r) => r.email === person.email)
			expect(row, `${person.name} is stored`).toBeTruthy()
			expect([row?.name, row?.type, row?.phone]).toEqual([
				person.name,
				person.type,
				person.phone,
			])
		}
	})

	test('a contact with one open deal of 250000 shows one KPI, €250,000 with 1 open', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const pipelines = await api.get(`${OR}/pipeline`, {
			params: { _limit: '1' },
		})
		const pipeline = ((await pipelines.json()).results ?? [])[0]
		expect(
			pipeline,
			'the instance has a pipeline to put the deal on',
		).toBeTruthy()
		const clientId = await create('client', {
			name: `${RUN} KPI Org`,
			type: 'organization',
			contactsUid: `e2e-kpi-${RUN}-org`,
		})
		const contactId = await create('contact', {
			name: `${RUN} Kees KPI`,
			client: clientId,
			contactsUid: `e2e-kpi-${RUN}-kees`,
		})
		await create('lead', {
			title: `${RUN} Big deal`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			client: clientId,
			contact: contactId,
			value: 250000,
			currency: 'EUR',
		})
		// An open deal of a colleague at the same client does not count.
		const colleague = await create('contact', {
			name: `${RUN} Collega KPI`,
			client: clientId,
			contactsUid: `e2e-kpi-${RUN}-col`,
		})
		await create('lead', {
			title: `${RUN} Other deal`,
			status: 'open',
			pipeline: String(pipeline.id ?? pipeline['@self']?.id),
			client: clientId,
			contact: colleague,
			value: 1000,
			currency: 'EUR',
		})

		await gotoAppRoute(page, `/contacts/${contactId}`)
		const kpi = page
			.locator('main')
			.getByRole('heading', { name: 'Open deals', exact: true })
		await expect(kpi).toHaveCount(1, { timeout: 60_000 })
		const block = kpi.locator(
			'xpath=ancestor::*[contains(concat(" ", @class, " "), " cn-widget-wrapper ")][1]',
		)
		await expect(block).toContainText('€250,000', { timeout: 30_000 })
		await expect(block.getByText('1 open', { exact: true })).toBeVisible()
		// The relationships are on the first tab, without opening another.
		await expect(
			page.getByRole('tab', { name: /^Overview/, selected: true }),
		).toBeVisible()
		await expect(
			page
				.locator('main')
				.getByRole('heading', { name: 'Relationships' })
				.first(),
		).toBeVisible()
	})
})
