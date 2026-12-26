/*
 * SPDX-FileCopyrightText: 2026 Pipelinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The refund list filters by status, reason and date range, through the
 * register's object query that the refund ledger reads from.
 * Maps to openspec/specs/pos-refund-return/spec.md.
 *
 * Each test makes its own refunds (reference RET-E2E-FLT-*) and deletes them
 * again, so the seeded ledger stays as the demo seed left it.
 */
import type { APIRequestContext } from '@playwright/test'
import { expect, test } from '@playwright/test'

const OBJECTS = '/index.php/apps/openregister/api/objects/pipelinq'
const AUTH = {
	Authorization: 'Basic ' + Buffer.from('admin:admin').toString('base64'),
	'OCS-APIRequest': 'true',
}
const PREFIX = 'RET-E2E-FLT-'

async function list(request: APIRequestContext, schema: string, query = '') {
	const res = await request.get(`${OBJECTS}/${schema}?_limit=200${query}`, {
		headers: AUTH,
	})
	expect(res.ok(), await res.text()).toBeTruthy()
	return (await res.json()).results as Array<Record<string, any>>
}

async function reasonId(request: APIRequestContext, code: string) {
	const row = (await list(request, 'refundReason')).find((r) => r.code === code)
	expect(row, `refund reason ${code} in the seed`).toBeTruthy()
	return row!.id as string
}

async function makeRefund(
	request: APIRequestContext,
	tag: string,
	status: string,
	refundReason: string,
	original: string,
) {
	const res = await request.post(`${OBJECTS}/posRefund`, {
		headers: AUTH,
		data: {
			reference: `${PREFIX}${tag}`,
			originalTransaction: original,
			cashier: 'admin',
			status,
			refundReason,
			paymentMethod: 'cash',
			refundAmount: 2.95,
			totalTax: 0.27,
		},
	})
	expect(res.ok(), await res.text()).toBeTruthy()
	return (await res.json()).id as string
}

const mine = (rows: Array<Record<string, any>>) =>
	rows.filter((r) => String(r.reference).startsWith(PREFIX))

// @e2e pos-refund-return::21-filter-refunds-by-status
// @e2e pos-refund-return::23-filter-by-date-range
test('the refund list filters by status, reason and date range', async ({ request }) => {
	const original = (await list(request, 'posTransaction')).find(
		(t) => t.reference === 'TXN-2026-0001',
	)!.id as string
	const unwanted = await reasonId(request, 'UNWANTED')
	const other = (await list(request, 'refundReason')).find(
		(r) => r.id !== unwanted,
	)!.id as string
	const ids = [
		await makeRefund(request, 'A', 'pending', unwanted, original),
		await makeRefund(request, 'B', 'rejected', unwanted, original),
		await makeRefund(request, 'C', 'pending', other, original),
	]
	try {
		const refs = (rows: Array<Record<string, any>>) =>
			mine(rows).map((r) => r.reference).sort()

		expect(refs(await list(request, 'posRefund', '&status=pending'))).toEqual([
			`${PREFIX}A`,
			`${PREFIX}C`,
		])
		expect(
			refs(await list(request, 'posRefund', `&refundReason=${unwanted}`)),
		).toEqual([`${PREFIX}A`, `${PREFIX}B`])
		expect(
			refs(
				await list(
					request,
					'posRefund',
					`&status=pending&refundReason=${unwanted}`,
				),
			),
		).toEqual([`${PREFIX}A`])

		const day = new Date().toISOString().slice(0, 10)
		const within = await list(
			request,
			'posRefund',
			`&@self[created][>=]=${day}`,
		)
		expect(refs(within)).toEqual([`${PREFIX}A`, `${PREFIX}B`, `${PREFIX}C`])
		const before = await list(
			request,
			'posRefund',
			'&@self[created][<]=2000-01-01',
		)
		expect(refs(before)).toEqual([])
	} finally {
		for (const id of ids) {
			await request.delete(`${OBJECTS}/posRefund/${id}`, { headers: AUTH })
		}
	}
})
