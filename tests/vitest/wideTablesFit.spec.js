/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tables that scrolled sideways at a 1100px window now fit: the
 * kassakoppeling audit log shows the register under the operator, and the
 * competitor watches let their cells wrap. No value is dropped, only moved to
 * a second line. (Social performance is a manifest table since pipelinq#6879;
 * socialPerformancePage.spec.js covers it.)
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-003
 * @spec openspec/changes/marketing-search-intelligence/specs/marketing-competitor-watches/spec.md#requirement-the-competitors-page-shows-what-changed-and-says-what-did-not-run
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnDataTable: {},
	CnPagination: {},
	CnStatusBadge: {},
}))
vi.mock('@nextcloud/vue', () => ({ NcNoteCard: {}, NcSelect: {} }))
vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => p }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))

globalThis.t = (app, text, vars = {}) =>
	String(text).replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole)

describe('competitor watches', () => {
	it('lets the table cells wrap', () => {
		const source = readFileSync(
			resolve(__dirname, '../../src/views/marketing/CompetitorWatches.vue'),
			'utf8',
		)
		const columns = source.match(/watchColumns\(\) \{[\s\S]*?\n\t\t\},/)[0]
		expect(columns).toMatch(/cellClass: 'cn-cell--wrap'/)
	})
})
