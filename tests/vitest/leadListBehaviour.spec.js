/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Leads list does, now that it is a declared index page: a row
 * opens the lead's detail page, the header offers Download and New lead, and
 * new leads are created in the lead dialog. The Call first opening sort, the
 * overdue mark, the default pipeline and the board look have their own suites
 * (leadCallFirstToggle, leadListOverdueRow, leadListDefaultPipeline,
 * leadBoardLook, leadsBoardLine); the pipeline the list opens on and the
 * stale threshold are chosen on the server (LeadPipelineDefaultTest,
 * LeadOpeningPipelineChooserTest, LeadListConfigTest).
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-list-view-mvp
 */

import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const leads = manifest.pages.find((page) => page.id === 'Leads')

describe('the Leads list', () => {
	it('is a declared index page of the lead schema on /leads', () => {
		expect(leads).toMatchObject({
			route: '/leads',
			type: 'index',
			config: { register: 'pipelinq', schema: 'lead' },
		})
		expect(leads.component).toBeUndefined()
	})

	it('opens a lead on its detail page from the row and from View', () => {
		expect(leads.config.rowClickToView).toBe(true)
		expect(leads.config.actions).toContainEqual(
			expect.objectContaining({
				id: 'view',
				handler: 'navigate',
				route: 'LeadDetail',
			}),
		)
		expect(manifest.pages.some((page) => page.id === 'LeadDetail')).toBe(true)
	})

	it('offers Download and a primary New lead button, creating in the lead dialog', () => {
		expect(leads.config.headerButtons).toEqual([
			{ action: 'export', label: 'Download' },
			{ action: 'add', variant: 'primary', icon: 'Plus', label: 'New lead' },
		])
		expect(leads.config.createModal).toBe('LeadCreateDialog')
		const registry = readFileSync(
			resolve(__dirname, '../../src/registry.js'),
			'utf8',
		)
		expect(registry).toMatch(/LeadCreateDialog\b/)
	})

	it('has no host component any more', () => {
		expect(
			existsSync(resolve(__dirname, '../../src/views/leads/LeadList.vue')),
		).toBe(false)
	})
})
