/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead list takes its stages from the default LEAD pipeline. A request
 * board marked default (Vragen en meldingen) is not a lead pipeline, so the
 * lead list must not read its stages.
 *
 * @spec openspec/specs/lead-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { defaultPipelineFor } from '../../src/services/pipelineUtils.js'

const requests = {
	id: 'p-req',
	title: 'Vragen en meldingen',
	isDefault: true,
	propertyMappings: [{ schemaSlug: 'request' }],
	stages: [{ name: 'Nieuw' }],
}
const sales = {
	id: 'p-sales',
	title: 'Verkoop',
	isDefault: false,
	propertyMappings: [{ schemaSlug: 'lead' }],
	stages: [{ name: 'Gekwalificeerd' }],
}
const salesDefault = { ...sales, id: 'p-sales-2', isDefault: true }
const unscoped = { id: 'p-any', title: 'Algemeen', isDefault: false, stages: [] }

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const leads = manifest.pages.find((page) => page.id === 'Leads')

describe('the default lead pipeline', () => {
	it('is the default among lead pipelines, else the first lead pipeline', () => {
		expect(defaultPipelineFor([requests, sales], 'lead')).toBe(sales)
		expect(defaultPipelineFor([requests, sales, salesDefault], 'lead')).toBe(
			salesDefault,
		)
		expect(defaultPipelineFor([requests, unscoped], 'lead')).toBe(unscoped)
		expect(defaultPipelineFor([requests], 'lead')).toBeNull()
		expect(defaultPipelineFor('nope', 'lead')).toBeNull()
	})

	it('opens the Leads list on the pipeline the server chose, as a removable filter', () => {
		// The server picks where the open leads are (REQ-RAF-021) and hands it
		// over as `defaultPipeline` in the config initial state: see
		// LeadPipelineDefaultTest and LeadOpeningPipelineChooserTest (phpunit).
		// Without one the optional token drops the filter.
		expect(leads.config.defaultFilters).toEqual({
			pipeline: '@config.defaultPipeline?',
		})
	})
})
