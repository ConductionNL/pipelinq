/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The client list exported as CSV from its Actions menu: every client under a
 * header row.
 *
 *   @e2e client-management::export-all-clients-as-csv
 *
 * Not export-filtered-clients-as-csv: on pipelinq main 62f005a the dialog
 * announces the filtered count ("Export 1 row matching the current filter")
 * but the file holds every client, with a search, a type filter or both.
 *
 * The clients are made through OpenRegister's object API and removed
 * afterwards; the export goes through the page and the downloaded file is read
 * back.
 *
 * @spec openspec/specs/client-management/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import fs from 'fs'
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
const made: string[] = []

/**
 * Create one client and remember it for the clean-up.
 *
 * @param name The name, after the run prefix.
 * @param type person or organization.
 * @param email The e-mail address.
 */
async function client(name: string, type: string, email: string): Promise<void> {
	const response = await api.post(`${OR}/client`, {
		data: {
			name: `${RUN} ${name}`,
			type,
			email,
			contactsUid: `e2e-cex-${RUN}-${made.length}`,
		},
	})
	expect(response.ok(), `creating a client: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	made.push(String(body.id ?? body['@self']?.id))
}

/**
 * Split CSV text into records of fields (RFC 4180: quoted fields, doubled
 * quotes, line breaks inside quotes).
 *
 * @param text The file.
 * @return The records.
 */
function parseCsv(text: string): string[][] {
	const records: string[][] = []
	let record: string[] = []
	let field = ''
	let quoted = false
	for (let i = 0; i < text.length; i++) {
		const c = text[i]
		if (quoted) {
			if (c === '"' && text[i + 1] === '"') {
				field += '"'
				i++
			} else if (c === '"') {
				quoted = false
			} else {
				field += c
			}
		} else if (c === '"') {
			quoted = true
		} else if (c === ',') {
			record.push(field)
			field = ''
		} else if (c === '\n' || c === '\r') {
			if (c === '\r' && text[i + 1] === '\n') {
				i++
			}
			record.push(field)
			records.push(record)
			record = []
			field = ''
		} else {
			field += c
		}
	}
	if (field !== '' || record.length > 0) {
		record.push(field)
		records.push(record)
	}
	return records.filter((r) => r.some((value) => value !== ''))
}

/**
 * Export the list as it stands to CSV and read the file back.
 *
 * @param page The page, on the client list.
 * @return The dialog's row count and the file's records as objects by header.
 */
async function exportCsv(page: Page): Promise<{
	announced: number
	header: string[]
	rows: Array<Record<string, string>>
}> {
	await page
		.locator('#content-vue')
		.getByRole('button', { name: 'Actions', exact: true })
		.first()
		.click()
	await page.getByRole('menuitem', { name: 'Export' }).click()
	const dialog = page.getByRole('dialog', { name: 'Export objects' })
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	const sentence = await dialog
		.getByText(/Export \d+ rows? matching the current filter/)
		.innerText()
	const announced = Number(sentence.match(/Export (\d+)/)?.[1])
	const format = dialog.getByRole('combobox', { name: 'Export format' })
	await format.click()
	await format.press('ArrowDown')
	await page
		.locator('[role=option], .vs__dropdown-option')
		.filter({ hasText: /CSV/ })
		.first()
		.click()
	const download = page.waitForEvent('download', { timeout: 60_000 })
	await dialog.getByRole('button', { name: 'Export', exact: true }).click()
	const file = await download
	expect(file.suggestedFilename()).toMatch(/\.csv$/)
	const path = await file.path()
	const [header, ...records] = parseCsv(
		fs.readFileSync(path, 'utf8').replace(/^\uFEFF/, ''),
	)
	const rows = records.map((record) =>
		Object.fromEntries(header.map((key, i) => [key, record[i] ?? ''])),
	)
	return { announced, header, rows }
}

test.describe('the client list exported as CSV', () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: ADMIN,
			extraHTTPHeaders: HEADERS,
		})
		await client('Export Org', 'organization', `org-${RUN}@export.example`)
		await client('Export Person One', 'person', `one-${RUN}@export.example`)
		await client('Export Person Two', 'person', `two-${RUN}@export.example`)
	})

	test.afterAll(async () => {
		for (const id of made.reverse()) {
			await api.delete(`${OR}/client/${id}`)
		}
		await api.dispose()
	})

	test('Export CSV without a filter gives every client under a header row', async ({
		page,
	}) => {
		test.setTimeout(150_000)
		const all = await api.get(`${OR}/client`, { params: { _limit: '1' } })
		const total = Number((await all.json()).total)
		expect(total).toBeGreaterThanOrEqual(3)

		await gotoAppRoute(page, '/clients')
		await expect(
			page.locator('#content-vue table tbody tr').first(),
		).toBeVisible({ timeout: 60_000 })
		const { announced, header, rows } = await exportCsv(page)

		for (const field of ['id', 'name', 'type', 'email', 'phone']) {
			expect(header, `the header row names ${field}`).toContain(field)
		}
		expect(announced).toBe(total)
		expect(rows).toHaveLength(total)
		const ours = rows.filter((row) => row.name.startsWith(`${RUN} Export`))
		expect(ours.map((row) => row.name).sort()).toEqual([
			`${RUN} Export Org`,
			`${RUN} Export Person One`,
			`${RUN} Export Person Two`,
		])
		expect(ours.find((row) => row.name === `${RUN} Export Org`)?.email).toBe(
			`org-${RUN}@export.example`,
		)
		expect(ours.find((row) => row.name === `${RUN} Export Org`)?.type).toBe(
			'organization',
		)
	})
})
