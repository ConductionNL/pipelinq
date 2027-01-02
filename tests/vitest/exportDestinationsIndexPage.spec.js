// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The export destination list is a manifest index page (story pipelinq#6992).
 * This checks where each function of the old list view is reachable now and
 * tests the registered Test connection row action.
 *
 * @spec openspec/changes/declarative-pages-mixed-1-export-destinations/specs/bi-export-and-data-warehouse-sink/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
const bus = vi.hoisted(() => ({ emit: vi.fn() }))
const exportApi = vi.hoisted(() => ({ testDestination: vi.fn() }))

vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/event-bus', () => bus)
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))
vi.mock('../../src/services/exportApi.js', () => ({ exportApi }))

const { testExportDestination } = await import('../../src/utils/exportDestinationTest.js')

const manifest = JSON.parse(readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'))
const registrySource = readFileSync(resolve(__dirname, '../../src/registry.js'), 'utf8')
const page = manifest.pages.find((p) => p.id === 'ExportDestinations')

describe('the ExportDestinations page in the manifest', () => {
	it('is an index page over the exportDestination schema with no component of its own', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.register).toBe('pipelinq')
		expect(page.config.schema).toBe('exportDestination')
		expect(page.config.columns).toEqual(['name', 'type', 'connectorSourceId', 'validationStatus', 'lastValidatedAt'])
	})

	it('opens a destination from its row and starts a new one from the header', () => {
		expect(page.config.rowRoute).toBe('ExportDestinationDetail')
		expect(page.config.showAdd).toBe(false)
		expect(page.config.headerActions).toContainEqual(expect.objectContaining({
			id: 'new-destination',
			handler: 'navigate',
			route: 'ExportDestinationNew',
		}))
	})

	it('offers Test connection as a row action through the registered handler', () => {
		expect(page.config.actions).toEqual([
			{ id: 'test-connection', label: 'Test connection', handler: 'testExportDestination' },
		])
		expect(registrySource).toContain("testExportDestination: {\n\t\tkind: 'handler',")
		expect(registrySource).not.toContain('ExportDestinationsView')
	})

	it('keeps the tab strip over jobs, destinations and runs', () => {
		expect(page.config.pageTabs.map((tab) => tab.route)).toEqual(['ExportJobs', 'ExportDestinations', 'ExportRuns'])
	})
})

describe('testExportDestination', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('tests the row and says the connection is valid, then refreshes the page', async () => {
		exportApi.testDestination.mockResolvedValue({ valid: true })
		await expect(testExportDestination({ actionId: 'test-connection', item: { id: 'd-1' } })).resolves.toBe(true)
		expect(exportApi.testDestination).toHaveBeenCalledWith('d-1')
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Connection valid')
		expect(bus.emit).toHaveBeenCalledWith('cn:page:refresh', {})
	})

	it('says the connection failed when the controller answers valid false', async () => {
		exportApi.testDestination.mockResolvedValue({ valid: false })
		await expect(testExportDestination({ item: { id: 'd-1' } })).resolves.toBe(false)
		expect(dialogs.showError).toHaveBeenCalledWith('Connection failed')
		expect(dialogs.showSuccess).not.toHaveBeenCalled()
		expect(bus.emit).toHaveBeenCalledWith('cn:page:refresh', {})
	})

	it('says the test could not run when the request fails', async () => {
		exportApi.testDestination.mockRejectedValue(new Error('403'))
		await expect(testExportDestination({ item: { id: 'd-1' } })).resolves.toBe(false)
		expect(dialogs.showError).toHaveBeenCalledWith('Connection test failed')
		expect(bus.emit).not.toHaveBeenCalled()
	})

	it('does nothing without a row', async () => {
		await expect(testExportDestination({})).resolves.toBe(false)
		expect(exportApi.testDestination).not.toHaveBeenCalled()
	})
})
