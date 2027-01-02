/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The pipeline board is the Leads list in its board view, whose columns are
 * the stages of the chosen pipeline (ConductionNL/pipelinq#6990). There is no
 * second index page over leads (ADR-097).
 *
 * @spec openspec/changes/declarative-pages-mixed-1-pipeline/specs/pipeline/spec.md
 */

import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const leads = manifest.pages.find((entry) => entry.id === 'Leads' && entry.route === '/leads')

describe('the pipeline board', () => {
	it('is a view of the Leads page, not a page of its own', () => {
		expect(manifest.pages.find((entry) => entry.id === 'Pipeline')).toBeUndefined()
		expect(leads.config.viewSwitch).toContain('board')
		expect(leads.config.viewSwitchLinks).toBeUndefined()
	})

	it('opens from the Pipeline menu entry as the board of Leads', () => {
		const entry = manifest.menu.find((item) => item.id === 'Pipeline')
		expect(entry).toMatchObject({ route: 'Leads', query: { _view: 'board' } })
	})

	it('takes its columns from the stages of the chosen pipeline', () => {
		const { board } = leads.config
		expect(board.statusField).toBe('stage')
		expect(board.narrow.field).toBe('pipeline')
		const [columns] = board.columnFields
		expect(columns.source.itemsPath).toBe('stages')
		expect(columns.source.narrowBy).toEqual({ field: '_parent', rowField: 'pipeline' })
		expect(columns.source.closedField).toBe('isClosed')
		expect(columns.source.capacityField).toBe('maxItems')
	})

	it('shows the client, value and score on a card', () => {
		expect(leads.config.board.cardFields).toEqual(['client', 'value', 'qualificationScore'])
	})
})
