/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The till's customer lookup settings as manifest config: a settings page on
 * /admin/pos-customer-link whose sections are the shared fields section, read
 * with GET and saved with POST on /api/admin/pos-customer-settings, and the
 * note with the till link. The pos-lookup admin tab mounts the same section.
 *
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 */

import { readFileSync } from 'fs'
import { resolve } from 'path'
import { beforeAll, describe, expect, it, vi } from 'vitest'

const FieldsSection = { name: 'CnSettingsFieldsSection' }
vi.mock('@conduction/nextcloud-vue', () => ({ CnSettingsFieldsSection: FieldsSection }))
vi.mock('vue', () => ({ h: (component, props) => ({ component, props }) }))

let section

beforeAll(async () => {
	globalThis.t = (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, key) => (key in vars ? String(vars[key]) : m))
	section = await import('../../src/views/admin/posCustomerSettingsSection.js')
})

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const registrySource = readFileSync(resolve(__dirname, '../../src/registry.js'), 'utf8')

describe('the POS customer lookup settings page', () => {
	it('is a settings page in the manifest, not a custom page', () => {
		const page = manifest.pages.find((p) => p.id === 'PosCustomerSettings')
		expect(page.route).toBe('/admin/pos-customer-link')
		expect(page.type).toBe('settings')
		expect(page.component).toBeUndefined()
		expect(page.config.saveMode).toBe('section')
		expect(page.config.sections.map((s) => s.component)).toEqual([
			'PosCustomerSettingsSection',
			'PosTillNoteSection',
		])
	})

	it('registers both sections and no longer the old page component', () => {
		expect(registrySource).toMatch(/PosCustomerSettingsSection: \{\n\t\tkind: 'section'/)
		expect(registrySource).toMatch(/PosTillNoteSection: \{\n\t\tkind: 'section'/)
		expect(registrySource).not.toContain('PosCustomerSettingsView')
		expect(registrySource).not.toContain('PosCustomerSettings.vue')
	})

	it('keeps the lookup form in the pos-lookup admin tab, still for admins only', () => {
		const settings = readFileSync(
			resolve(__dirname, '../../src/views/settings/Settings.vue'),
			'utf8',
		)
		expect(settings).toContain('<PosCustomerSettingsSection v-if="isAdmin && isConfigured" />')
	})
})

describe('the lookup section', () => {
	it('reads with GET and saves every field with POST on the admin endpoint, under settings', () => {
		const props = section.posCustomerSettingsProps()
		expect(props.url).toBe('/apps/pipelinq/api/admin/pos-customer-settings')
		expect(props.saveMethod).toBe('POST')
		expect(props.valuesPath).toBe('settings')
		expect(props.saveAll).toBe(true)
		expect(props.fields.map((f) => f.key)).toEqual([
			'customerSearchFields',
			'customerHistoryDepth',
			'enablePipelinqSync',
			'requireCustomerForOnAccount',
		])
	})

	it('requires at least one search field and offers name, email and phone, all on by default', () => {
		const fields = section.posCustomerSettingsProps().fields
		const search = fields.find((f) => f.key === 'customerSearchFields')
		expect(search.type).toBe('checkboxes')
		expect(search.required).toBe(true)
		expect(search.options.map((o) => o.value)).toEqual(['name', 'email', 'phone'])
		expect(search.default).toEqual(['name', 'email', 'phone'])
	})

	it('offers the history depth from the last 5 transactions, 10 by default', () => {
		const depth = section.posCustomerSettingsProps().fields.find((f) => f.key === 'customerHistoryDepth')
		expect(depth.type).toBe('select')
		expect(depth.required).toBe(true)
		expect(depth.default).toBe(10)
		expect(depth.options).toEqual([
			{ value: 5, label: 'Last 5 transactions' },
			{ value: 10, label: 'Last 10 transactions' },
			{ value: 20, label: 'Last 20 transactions' },
			{ value: 50, label: 'Last 50 transactions' },
		])
	})

	it('has the consent sync and the on-account invariant as switches that default to on', () => {
		const fields = section.posCustomerSettingsProps().fields
		for (const key of ['enablePipelinqSync', 'requireCustomerForOnAccount']) {
			const field = fields.find((f) => f.key === key)
			expect(field.type).toBe('switch')
			expect(field.default).toBe(true)
		}
	})

	it('renders the shared fields section with those props', () => {
		const node = section.PosCustomerSettingsSection.render()
		expect(node.component).toBe(FieldsSection)
		expect(node.props.url).toBe('/apps/pipelinq/api/admin/pos-customer-settings')
	})
})

describe('the till note', () => {
	it('links to the till and reads or saves nothing', () => {
		const props = section.posTillNoteProps()
		expect(props.name).toBe('Where cashiers see this')
		expect(props.url).toBeUndefined()
		expect(props.appId).toBeUndefined()
		expect(props.fields).toEqual([
			{ key: 'openTill', label: 'Open the till', type: 'action', href: '/apps/pipelinq/pos/new' },
		])
		expect(section.PosTillNoteSection.render().props.fields[0].href).toBe('/apps/pipelinq/pos/new')
	})
})
