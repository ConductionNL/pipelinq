// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `/pipeline?pipeline=<id or slug>` opens the board on that pipeline.
 *
 * @spec openspec/changes/pipeline-deep-link/specs/pipeline/spec.md
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'
import { findLinkedPipeline, pipelineSlug } from '../../src/services/pipelineDeepLink.js'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/store.js', () => ({ initializeStores: vi.fn() }))
vi.mock('@nextcloud/vue', () => ({
	NcActionButton: {},
	NcActionCaption: {},
	NcActionCheckbox: {},
	NcActions: {},
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcLoadingIcon: {},
	NcNoteCard: {},
	NcSelect: {},
	NcTextField: {},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnActionsBar: {},
	CnPageHeader: {},
	CnBuildiqEditButton: {},
	CnQuickFilterBar: {},
	openRowTarget: vi.fn(),
	useLook: () => ({ isBoard: false, lookClass: '' }),
}))
vi.mock('../../src/dialogs/LeadCreateDialog.vue', () => ({ default: {} }))
vi.mock('../../src/components/leadScore/LeadScoreBadge.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/PipelineFormDialog.vue', () => ({ default: {} }))
vi.mock('../../src/views/pipeline/PipelineCard.vue', () => ({ default: {} }))

const pipelines = [
	{ id: 'p-sales', title: 'Sales Pipeline', isDefault: true },
	{ id: 'p-uitbreidingen', title: 'Uitbreidingen bij klanten' },
	{ id: 'p-eigen', title: 'Eigen slug', slug: 'partners' },
	{ id: 'p-meta', title: 'Meta slug', '@self': { slug: 'via-metadata' } },
	{ id: 'p-accent', title: 'Coöperatie één' },
]

describe('pipelineSlug', () => {
	it('lowers, drops accents and joins words with one hyphen', () => {
		expect(pipelineSlug('Uitbreidingen bij klanten')).toBe('uitbreidingen-bij-klanten')
		expect(pipelineSlug('  Coöperatie   één!  ')).toBe('cooperatie-een')
		expect(pipelineSlug('')).toBe('')
		expect(pipelineSlug(null)).toBe('')
	})
})

describe('findLinkedPipeline', () => {
	it('matches the id first', () => {
		expect(findLinkedPipeline(pipelines, 'p-uitbreidingen')).toBe('p-uitbreidingen')
	})

	it('matches the title as a slug', () => {
		expect(findLinkedPipeline(pipelines, 'uitbreidingen-bij-klanten')).toBe('p-uitbreidingen')
		expect(findLinkedPipeline(pipelines, 'cooperatie-een')).toBe('p-accent')
	})

	it('matches the object\'s own slug and its metadata slug', () => {
		expect(findLinkedPipeline(pipelines, 'partners')).toBe('p-eigen')
		expect(findLinkedPipeline(pipelines, 'via-metadata')).toBe('p-meta')
	})

	it('reads the first value of a repeated query parameter', () => {
		expect(findLinkedPipeline(pipelines, ['sales-pipeline', 'p-eigen'])).toBe('p-sales')
	})

	it('answers null without a value or a match, so the board opens as it does by itself', () => {
		expect(findLinkedPipeline(pipelines, undefined)).toBeNull()
		expect(findLinkedPipeline(pipelines, '')).toBeNull()
		expect(findLinkedPipeline(pipelines, '---')).toBeNull()
		expect(findLinkedPipeline(pipelines, 'bestaat-niet')).toBeNull()
		expect(findLinkedPipeline([], 'p-sales')).toBeNull()
		expect(findLinkedPipeline(null, 'p-sales')).toBeNull()
	})
})

describe('PipelineBoard with ?pipeline=', () => {
	let board

	beforeAll(async () => {
		globalThis.t = (app, text) => text
		board = (await import('../../src/views/pipeline/PipelineBoard.vue')).default
	})

	/**
	 * A board context for `mounted`, with the address's query.
	 *
	 * @param {object} query The route query.
	 * @return {object} The context.
	 */
	function boardContext(query) {
		const ctx = {
			loading: false,
			pipelines,
			selectedPipelineId: null,
			allLeads: [],
			$route: { query },
			objectStore: { fetchCollection: vi.fn() },
			fetchAllLeads: vi.fn().mockResolvedValue([{ id: 'l1', pipeline: 'p-sales', stage: 'New', status: 'open' }]),
			fetchPipelineItems: vi.fn(),
			syncLiveSubscriptions: vi.fn(),
		}
		ctx.linkedPipelineId = board.methods.linkedPipelineId.bind(ctx)
		return ctx
	}

	it('opens on the pipeline the slug names instead of the busiest default', async () => {
		const ctx = boardContext({ pipeline: 'uitbreidingen-bij-klanten' })
		await board.mounted.call(ctx)
		expect(ctx.selectedPipelineId).toBe('p-uitbreidingen')
		expect(ctx.fetchPipelineItems).toHaveBeenCalled()
	})

	it('opens where the open leads are when the link names nothing', async () => {
		const ctx = boardContext({ pipeline: 'bestaat-niet' })
		await board.mounted.call(ctx)
		expect(ctx.selectedPipelineId).toBe('p-sales')
	})
})
