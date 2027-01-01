// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The export destination pages are manifest form pages (story pipelinq#6996).
 * This checks what the manifest declares for them (the fields, which ones
 * depend on the transport, where the record is read and saved) and the one
 * registered action the edit page mounts: Test connection.
 *
 * @spec openspec/changes/declarative-pages-mixed-2-export-destination-new/specs/bi-export-and-data-warehouse-sink/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
const exportApi = vi.hoisted(() => ({ testDestination: vi.fn() }))

vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('../../src/services/exportApi.js', () => ({ exportApi }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		inheritAttrs: false,
		props: { disabled: Boolean },
		emits: ['click'],
		render() {
			return h('button', { disabled: this.disabled, onClick: () => this.$emit('click') }, this.$slots.default?.())
		},
	},
}))

const { default: ExportDestinationTestAction } =
	await import('../../src/components/export/ExportDestinationTestAction.vue')

const manifest = JSON.parse(readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'))
const registrySource = readFileSync(resolve(__dirname, '../../src/registry.js'), 'utf8')
const page = (id) => manifest.pages.find((p) => p.id === id)
const CREDENTIAL_FIELDS = ['connectorSourceId', 'pathTemplate', 'compression', 'namingConvention', 'encryptionEnabled']

function mountAction (params = {}) {
  return mount(ExportDestinationTestAction, {
	global: {
		mocks: { t: (_app, s) => s, $route: { params } },
	},
})
}

describe('export destination pages in the manifest', () => {
	it.each(['ExportDestinationNew', 'ExportDestinationDetail'])('%s is a form page over the exportDestination schema', (id) => {
		const p = page(id)
		expect(p.type).toBe('form')
		expect(p.component).toBeUndefined()
		expect(p.config.register).toBe('pipelinq')
		expect(p.config.schema).toBe('exportDestination')
		expect(p.config.cancelRoute).toBe('/export/destinations')
		expect(p.config.fields.map((f) => f.key)).toEqual(['name', 'type', ...CREDENTIAL_FIELDS])
	})

	it('shows the credential fields only for a transport that is not mail', () => {
		for (const id of ['ExportDestinationNew', 'ExportDestinationDetail']) {
			const fields = page(id).config.fields
			for (const key of CREDENTIAL_FIELDS) {
				expect(fields.find((f) => f.key === key).visibleWhen).toEqual({ field: 'type', op: 'neq', value: 'mail' })
			}
			expect(fields.find((f) => f.key === 'name').visibleWhen).toBeUndefined()
		}
	})

	it('offers the same transports and compressions as the old form, with the same defaults', () => {
		const fields = page('ExportDestinationNew').config.fields
		const type = fields.find((f) => f.key === 'type')
		expect(type.enum).toEqual(['s3', 'azure', 'gcs', 'bigquery', 'snowflake', 'sftp', 'postgres', 'mail'])
		expect(type.default).toBe('s3')
		const compression = fields.find((f) => f.key === 'compression')
		expect(compression.enum).toEqual(['none', 'gzip', 'snappy', 'zstd'])
		expect(compression.default).toBe('none')
		expect(fields.find((f) => f.key === 'name').validation).toEqual({ required: true })
	})

	it('creates on the new page and reads and saves the route record on the detail page', () => {
		expect(page('ExportDestinationNew').config.mode).toBe('create')
		expect(page('ExportDestinationNew').config.loadEndpoint).toBeUndefined()
		const detail = page('ExportDestinationDetail')
		expect(detail.config.mode).toBe('edit')
		expect(detail.config.loadEndpoint).toBe('/apps/openregister/api/objects/pipelinq/exportDestination/:id')
		expect(detail.config.submitEndpoint).toBe('/apps/openregister/api/objects/pipelinq/exportDestination/{id}')
		expect(detail.actionsComponent).toBe('ExportDestinationTestAction')
	})

	it('registers the test action and no longer the old form view', () => {
		expect(registrySource).toContain("ExportDestinationTestAction: {\n\t\tkind: 'actions',")
		expect(registrySource).not.toContain('ExportDestinationFormView')
		expect(JSON.stringify(manifest)).not.toContain('ExportDestinationFormView')
	})
})

describe('ExportDestinationTestAction', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('renders nothing without a destination in the route', () => {
		const wrapper = mountAction()
		expect(wrapper.find('button').exists()).toBe(false)
	})

	it('tests the destination in the route and reports a valid connection', async () => {
		exportApi.testDestination.mockResolvedValue({ valid: true })
		const wrapper = mountAction({ id: 'd-1' })
		await wrapper.find('button').trigger('click')
		await flushPromises()
		expect(exportApi.testDestination).toHaveBeenCalledWith('d-1')
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Connection valid')
		expect(wrapper.vm.busy).toBe(false)
	})

	it('reports a failed connection', async () => {
		exportApi.testDestination.mockResolvedValue({ valid: false })
		const wrapper = mountAction({ id: 'd-1' })
		await wrapper.find('button').trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Connection failed')
		expect(dialogs.showSuccess).not.toHaveBeenCalled()
	})

	it('reports a test that could not run', async () => {
		exportApi.testDestination.mockRejectedValue(new Error('boom'))
		const wrapper = mountAction({ id: 'd-1' })
		await wrapper.find('button').trigger('click')
		await flushPromises()
		expect(dialogs.showError).toHaveBeenCalledWith('Connection test failed')
		expect(wrapper.vm.busy).toBe(false)
	})
})
