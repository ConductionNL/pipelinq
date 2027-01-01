/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The Pipeline page is manifest config over the Leads list, drawn as a board
 * whose columns are the stages of the chosen pipeline (ConductionNL/pipelinq#6990).
 *
 * @spec openspec/changes/declarative-pages-mixed-1-pipeline/specs/pipeline/spec.md
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const page = manifest.pages.find((entry) => entry.id === 'Pipeline')

describe('the Pipeline page', () => {
	it('is a declared index over the lead schema, not a custom view', () => {
		expect(page.route).toBe('/pipeline')
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.schema).toBe('lead')
		expect(page.config.viewMode).toBe('board')
	})

	it('offers Download and New lead in the header', () => {
		const actions = page.config.headerButtons.map((button) => button.action)
		expect(actions).toEqual(['export', 'add'])
	})

	it('takes its columns from the stages of the chosen pipeline', () => {
		const { board } = page.config
		expect(board.statusField).toBe('stage')
		expect(board.narrow.field).toBe('pipeline')
		const [columns] = board.columnFields
		expect(columns.source.itemsPath).toBe('stages')
		expect(columns.source.narrowBy).toEqual({ field: '_parent', rowField: 'pipeline' })
		expect(columns.source.closedField).toBe('isClosed')
		expect(columns.source.capacityField).toBe('maxItems')
	})

	it('shows the client, value and score on a card', () => {
		expect(page.config.board.cardFields).toEqual(['client', 'value', 'qualificationScore'])
	})

	it('reaches the pipeline settings through the Pipelines page', () => {
		const [action] = page.config.headerActions
		expect(action).toMatchObject({ label: 'Pipeline settings', handler: 'navigate', route: 'Pipelines' })
	})

	it('links the table view back to the Leads page', () => {
		expect(page.config.viewSwitchLinks.table.route).toBe('Leads')
	})
})
