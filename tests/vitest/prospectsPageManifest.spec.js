/**
 * The prospects page is manifest config over the app's own endpoint: the
 * lenses reach the endpoint as the `lens` parameter, the row action calls the
 * server route that adds a prospect as a client, and the abroad lookup keeps
 * a page of its own.
 *
 * @spec openspec/changes/declarative-pages-g1/tasks.md#task-2.1
 */
import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/45-prospects.json'

const page = fragment.pages.find((entry) => entry.id === 'Prospects')
const config = page.config

describe('the Prospects page', () => {
	it('is an index over the prospects endpoint with every row returned', () => {
		expect(page.type).toBe('index')
		expect(config.entitySource).toBe('endpoint')
		expect(config.sourceConfig).toMatchObject({
			url: '/apps/pipelinq/api/prospects',
			rowsPath: 'prospects',
			limit: 0,
		})
		expect(config.rowKey).toBe('kvkNumber')
	})

	it('offers the lenses as quick filters on the lens parameter', () => {
		const lenses = config.quickFilters.map((tab) => tab.filter.lens)
		expect(lenses).toEqual([undefined, 'good-fit', 'new'])
	})

	it('shows the score band the endpoint computes', () => {
		const band = config.columns.find((column) => column.key === 'scoreBand')
		expect(band.enum).toEqual(['high', 'medium', 'low'])
	})

	it('adds a prospect as a client through the server route, keyed on its KVK number', () => {
		const action = config.actions.find((entry) => entry.id === 'add-as-client')
		expect(action).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/pipelinq/api/prospects/@objectId/client',
		})
	})

	it('opens the abroad lookup as its own page', () => {
		const target = config.headerActions.find(
			(entry) => entry.id === 'company-abroad',
		)
		const abroad = fragment.pages.find((entry) => entry.route === target.target)
		expect(abroad.component).toBe('CompanyAbroadLookup')
	})
})
