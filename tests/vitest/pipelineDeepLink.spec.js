/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `/pipeline?pipeline=<id or slug>` opens the board on that pipeline.
 *
 * @spec openspec/changes/pipeline-deep-link/specs/pipeline/spec.md
 */

import { describe, expect, it } from 'vitest'
import { findLinkedPipeline, pipelineSlug } from '../../src/services/pipelineDeepLink.js'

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
