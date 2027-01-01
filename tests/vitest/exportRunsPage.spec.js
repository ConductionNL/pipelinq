/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The export run history is a declared index page: where each function the old
 * hand-written list offered is reachable.
 *
 * @spec openspec/changes/declarative-pages-mixed-1-export-runs/specs/bi-export-board/spec.md
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const registrySource = fs.readFileSync(path.join(__dirname, '../../src/registry.js'), 'utf8')

const page = manifest.pages.find((entry) => entry.id === 'ExportRuns')

describe('the ExportRuns page', () => {
	it('is an index over the exportRun schema and names no component', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/export/runs')
		expect(page.config).toMatchObject({ register: 'pipelinq', schema: 'exportRun', showAdd: false, rowRoute: 'ExportRunDetail' })
		expect(registrySource).not.toContain('ExportRunsView')
	})

	it('lists newest start first with the same columns as before', () => {
		expect(page.config.sortKey).toBe('startedAt')
		expect(page.config.sortOrder).toBe('desc')
		expect(page.config.columns).toEqual(['jobId', 'status', 'rowCount', 'byteCount', 'startedAt', 'endedAt'])
	})

	it('offers Retry as a row action only for failed, partial and skipped runs', () => {
		const retry = page.config.actions.find((action) => action.id === 'retry')
		expect(retry).toMatchObject({ type: 'api-call', method: 'POST', url: '/apps/pipelinq/api/export/runs/{objectId}/retry' })
		expect(retry.visibleWhen).toEqual({ field: 'status', op: 'in', value: ['failed', 'partial', 'skipped_overlap'] })
	})

	it('keeps the tab strip over jobs, destinations and runs', () => {
		expect(page.config.pageTabs.map((tab) => tab.route)).toEqual(['ExportJobs', 'ExportDestinations', 'ExportRuns'])
	})
})
