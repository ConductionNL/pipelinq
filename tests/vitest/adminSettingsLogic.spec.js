// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin settings page's own logic, run against a plain component context:
 * the root page (tabs and breadcrumbs, the configuration it hands the tabs)
 * and each tab component (the register groups, saving the configuration and
 * the xWiki settings, the xWiki status check, and the tag usage counts).
 *
 * @spec openspec/specs/admin-settings/spec.md
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.n = (app, one, many, count, vars = {}) =>
		globalThis
			.t(app, count === 1 ? one : many, vars)
			.replace('%n', String(count))
})

const stub = (name) => ({ default: { name, render: () => null } })
const nc = (name) => ({ name, render: () => null })
vi.mock('@nextcloud/vue', () => ({
	NcButton: nc('NcButton'),
	NcLoadingIcon: nc('NcLoadingIcon'),
	NcNoteCard: nc('NcNoteCard'),
	NcSettingsSection: nc('NcSettingsSection'),
	NcTextField: nc('NcTextField'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnAdminSettingsShell: nc('A'),
	CnChipListManager: nc('B'),
	CnConnectionsPanel: nc('C'),
	CnRegisterMapping: nc('D'),
	CnSettingsFieldsSection: nc('E'),
}))
vi.mock('../../src/views/settings/AccessibilitySettings.vue', () => stub('Ac'))
vi.mock('../../src/store/modules/leadSources.js', () => ({
	useLeadSourcesStore: () => ({}),
}))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/modules/requestChannels.js', () => ({
	useRequestChannelsStore: () => ({}),
}))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({}),
}))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => (key === 'version' ? '1.2.3' : fallback),
}))
vi.mock('../../src/components/admin/AgentProfileSettings.vue', () => stub('A'))
vi.mock('../../src/components/admin/ForecastSettings.vue', () => stub('B'))
vi.mock('../../src/components/admin/PortalSettings.vue', () => stub('C'))
vi.mock('../../src/components/admin/SkillSettings.vue', () => stub('D'))
vi.mock('../../src/views/admin/posCustomerSettingsSection.js', () => ({
	PosCustomerSettingsSection: stub('E').default,
}))
vi.mock('../../src/views/settings/CtiEventLog.vue', () => stub('F'))
vi.mock('../../src/views/settings/BackgroundServiceAccountSettings.vue', () =>
	stub('BackgroundServiceAccountSettings'),
)
vi.mock('../../src/views/settings/TicketMailboxSettings.vue', () =>
	stub('TicketMailboxSettings'),
)
vi.mock('../../src/views/settings/RelationshipTypeSettings.vue', () =>
	stub('RelationshipTypeSettings'),
)
vi.mock('../../src/views/settings/ClientCustomFieldSettings.vue', () =>
	stub('ClientCustomFieldSettings'),
)
vi.mock('../../src/views/settings/TaskTemplateSettings.vue', () =>
	stub('TaskTemplateSettings'),
)
vi.mock('../../src/views/settings/RequestTemplateSettings.vue', () =>
	stub('RequestTemplateSettings'),
)
vi.mock('../../src/views/settings/HolidayCalendarSettings.vue', () =>
	stub('HolidayCalendarSettings'),
)
vi.mock('../../src/views/settings/EstimationScaleSettings.vue', () =>
	stub('EstimationScaleSettings'),
)
vi.mock('../../src/views/settings/QuoteSettings.vue', () => stub('QuoteSettings'))
vi.mock('../../src/views/settings/NoteTemplateSettings.vue', () =>
	stub('NoteTemplateSettings'),
)
vi.mock('../../src/views/settings/SlaPolicySettings.vue', () =>
	stub('SlaPolicySettings'),
)
vi.mock('../../src/views/settings/ScoreCriteriaSettings.vue', () =>
	stub('ScoreCriteriaSettings'),
)
vi.mock('../../src/views/settings/RoutingRulesSettings.vue', () =>
	stub('RoutingRulesSettings'),
)
vi.mock('../../src/views/settings/CtiSettings.vue', () => stub('G'))
vi.mock('../../src/views/settings/DeliverabilitySettings.vue', () => stub('H'))
vi.mock('../../src/views/settings/DetectedIntegrations.vue', () => stub('I'))
vi.mock('../../src/views/settings/MailingListEmbedSettings.vue', () => stub('J'))
vi.mock('../../src/views/settings/MarketingTrafficSettings.vue', () => stub('K'))
vi.mock('../../src/views/settings/MenuStructureSettings.vue', () => stub('L'))
vi.mock('../../src/views/settings/MessagingSettings.vue', () => stub('M'))
vi.mock('../../src/views/settings/PaymentSettingsForm.vue', () => stub('N'))
vi.mock('../../src/views/settings/PipelineManager.vue', () => stub('O'))
vi.mock('../../src/views/settings/PosRoleManager.vue', () => stub('P'))
vi.mock('../../src/views/settings/PosStaffManager.vue', () => stub('Q'))
vi.mock('../../src/views/settings/PosTenderTypeManager.vue', () => stub('R'))
vi.mock('../../src/views/settings/ProductCategoryManager.vue', () => stub('S'))
vi.mock('../../src/views/settings/ProspectSettings.vue', () => stub('T'))
vi.mock('../../src/views/settings/TagManager.vue', () => stub('U'))
vi.mock('../../src/views/settings/ScorecardManager.vue', () => stub('Sc'))
vi.mock('../../src/views/settings/VatRatesSettings.vue', () => stub('V'))
vi.mock('../../src/views/settings/WebChatSettings.vue', () => stub('Wc'))

const { default: Settings } = await import('../../src/views/settings/Settings.vue')
const { default: GeneralTab } =
	await import('../../src/views/settings/tabs/GeneralTab.vue')
const { default: ConnectionsTab } =
	await import('../../src/views/settings/tabs/ConnectionsTab.vue')
const { default: IntegrationsTab } =
	await import('../../src/views/settings/tabs/IntegrationsTab.vue')
const { default: PosTab } = await import('../../src/views/settings/tabs/PosTab.vue')
const { default: MarketingTab } =
	await import('../../src/views/settings/tabs/MarketingTab.vue')
const { default: adminTab } =
	await import('../../src/views/settings/tabs/adminTab.js')

globalThis.t = (app, text, vars = {}) =>
	text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))

/**
 * A component context with its props and data set, its computed values as
 * getters, its methods bound, `$emit` spied on and its stores doubled.
 *
 * @param {object} component The component options.
 * @param {object} [state] Props and data to set.
 * @return {object} The context.
 */
function context(component, state = {}) {
	const stores = {
		settingsStore: {
			fetchSettings: vi.fn(),
			saveSettings: vi.fn(),
			config: null,
			isAdmin: true,
		},
		leadSourcesStore: {
			tags: ['web'],
			loading: false,
			fetchSources: vi.fn(),
			addSource: vi.fn(),
			removeSource: vi.fn(),
			renameSource: vi.fn(),
		},
		requestChannelsStore: {
			tags: ['phone'],
			loading: true,
			fetchChannels: vi.fn(),
			addChannel: vi.fn(),
			removeChannel: vi.fn(),
			renameChannel: vi.fn(),
		},
		objectStore: {
			objectTypeRegistry: {
				lead: { register: 'r', schema: 'lead' },
				ticket: { register: 'r', schema: 'ticket' },
			},
		},
	}
	const props = { config: {}, isAdmin: false, isConfigured: false, ...state }
	const ctx = { ...props, $emit: vi.fn() }
	Object.assign(ctx, component.data ? component.data.call(ctx) : {}, state)
	const mixins = component.mixins || []
	const computed = Object.assign(
		{},
		...mixins.map((m) => m.computed || {}),
		component.computed,
	)
	const methods = Object.assign(
		{},
		...mixins.map((m) => m.methods || {}),
		component.methods,
	)
	for (const [name, def] of Object.entries(computed)) {
		if (name in stores) {
			Object.defineProperty(ctx, name, {
				get: () => stores[name],
				configurable: true,
			})
		} else {
			Object.defineProperty(ctx, name, {
				get: () => def.call(ctx),
				configurable: true,
			})
		}
	}
	for (const [name, fn] of Object.entries(methods)) {
		ctx[name] = fn.bind(ctx)
	}
	return ctx
}

/**
 * The root page's context.
 *
 * @param {object} [state] Data to set.
 * @return {object} The context.
 */
function page(state = {}) {
	return context(Settings, state)
}

beforeEach(() => {
	globalThis.OC = { requestToken: 'tok' }
	vi.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	vi.unstubAllGlobals()
	vi.restoreAllMocks()
	window.history.replaceState({}, '', '/')
})

describe('tabs', () => {
	it('opens the tab named in the fragment, else the first', () => {
		window.history.replaceState({}, '', '/#portal')
		expect(Settings.data().activeTab).toBe('portal')
		expect(Settings.data().pendingSection).toBe('')
		window.history.replaceState({}, '', '/#nope')
		expect(Settings.data().activeTab).toBe('general')
		window.history.replaceState({}, '', '/?tab=nope')
		expect(Settings.data().activeTab).toBe('general')
		expect(window.location.search).toBe('?tab=nope')
		expect(Settings.data().appVersion).toBe('1.2.3')
	})

	it('rewrites an old ?tab= link to the fragment and keeps the section it named', () => {
		window.history.replaceState(
			{},
			'',
			'/settings/admin/pipelinq?tab=connections#section-cti',
		)
		const data = Settings.data()
		expect([data.activeTab, data.pendingSection]).toEqual([
			'connections',
			'section-cti',
		])
		expect(window.location.search).toBe('')
		expect(window.location.hash).toBe('#connections')

		window.history.replaceState(
			{},
			'',
			'/settings/admin/pipelinq?tab=portal&subtab=audit',
		)
		expect(Settings.data().activeTab).toBe('portal')
		expect(window.location.search).toBe('?subtab=audit')
		expect(window.location.hash).toBe('#portal')
	})

	it('scrolls to the section an old link named once, and drops a missing one', () => {
		const section = document.createElement('div')
		section.id = 'section-cti'
		section.scrollIntoView = vi.fn()
		document.body.appendChild(section)
		const p = page({ pendingSection: 'section-cti' })
		p.scrollToPendingSection()
		p.scrollToPendingSection()
		expect(section.scrollIntoView).toHaveBeenCalledTimes(1)
		expect(p.pendingSection).toBe('')
		section.remove()

		const q = page({ pendingSection: 'section-gone' })
		expect(() => q.scrollToPendingSection()).not.toThrow()
		expect(q.pendingSection).toBe('')
	})

	it('titles the page and the breadcrumb per tab', () => {
		const p = page()
		expect(p.adminTabs.map((tab) => tab.id)).toEqual([
			'general',
			'connections',
			'integrations',
			'pos',
			'pos-lookup',
			'marketing',
			'portal',
		])
		expect([p.pageTitle, p.breadcrumbs.length, p.breadcrumbNote]).toEqual([
			'Pipelinq settings',
			2,
			'Set up your Pipelinq installation',
		])
		p.onTabChange('pos')
		expect([p.pageTitle, p.breadcrumbs.at(-1).label, p.breadcrumbNote]).toEqual([
			'Pipelinq settings: point of sale',
			'Point of sale',
			'Only when the module is on',
		])
		p.activeTab = 'gone'
		expect(p.openTab.id).toBe('general')
		expect(p.breadcrumbs[0].href).toContain('/settings/admin')
	})

	it('offers the links, connection kinds and register groups the tabs need', () => {
		expect(context(PosTab).posCustomerLookupUrl).toBe('#pos-lookup')
		expect(context(MarketingTab).labelRenameUrl).toMatch(
			/\/apps\/pipelinq\/api\/labels\/\{id\}\/rename$/,
		)
		const integrations = context(IntegrationsTab)
		expect(integrations.integriqUrl).toContain('/apps/integriq/')
		expect(integrations.connectionKinds['social-x']).toEqual({
			kind: 'Social network',
			icon: 'ShareVariant',
		})
		const general = context(GeneralTab)
		expect(general.registerGroups.length).toBeGreaterThan(0)
		for (const group of general.registerGroups) {
			expect(group.types.length).toBeGreaterThan(0)
			expect(Object.keys(group.types[0])).toEqual([
				'slug',
				'label',
				'description',
			])
		}
		expect([
			general.leadSourceTags,
			general.leadSourcesLoading,
			general.requestChannelTags,
			general.requestChannelsLoading,
		]).toEqual([['web'], false, ['phone'], true])
	})

	it('draws one component per tab and hands each the configuration', () => {
		expect(Object.keys(Settings.components).sort()).toEqual([
			'CnAdminSettingsShell',
			'ConnectionsTab',
			'GeneralTab',
			'IntegrationsTab',
			'MarketingTab',
			'PortalSettings',
			'PosCustomerSettingsSection',
			'PosTab',
		])
		for (const tab of [GeneralTab, ConnectionsTab, PosTab, MarketingTab]) {
			expect(tab.mixins).toEqual([adminTab])
			expect(tab.emits).toContain('sectionSaved')
		}
		expect(Object.keys(adminTab.props)).toEqual([
			'config',
			'isAdmin',
			'isConfigured',
		])
		expect(adminTab.inheritAttrs).toBe(false)
	})

	it('draws the ticket mailboxes on Algemeen, as board PqAdmin, not on Koppelingen', () => {
		expect(GeneralTab.components).toHaveProperty('TicketMailboxSettings')
		expect(ConnectionsTab.components).not.toHaveProperty('TicketMailboxSettings')
	})
})

describe('configuration', () => {
	it('knows when a register is configured, and takes what a tab saved', () => {
		const p = page()
		expect(p.isConfigured).toBe(false)
		p.onSectionSaved({ register: 'r1' })
		p.onSectionSaved(null)
		expect([p.config, p.isConfigured]).toEqual([{ register: 'r1' }, true])
		p.onConfigChange({ register: 'r2' })
		p.onConfigChange(null)
		expect(p.config).toEqual({ register: 'r2' })
		p.onReimported({ config: { register: 'r3' } })
		p.onReimported({})
		expect(p.config).toEqual({ register: 'r3' })
	})

	it('hands what a section or the marketing traffic saved to the page', () => {
		for (const tab of [GeneralTab, ConnectionsTab, PosTab, MarketingTab]) {
			const c = context(tab)
			c.onSectionSaved({ a: 1 })
			expect(c.$emit).toHaveBeenCalledWith('sectionSaved', { a: 1 })
		}
		const marketing = context(MarketingTab)
		marketing.onMarketingTrafficSaved({ register: 'r2' })
		marketing.onMarketingTrafficSaved(null)
		expect(marketing.$emit.mock.calls).toEqual([
			['configChange', { register: 'r2' }],
		])
	})

	it('reloads the configuration after a failed reimport', async () => {
		const p = page()
		p.settingsStore.fetchSettings.mockResolvedValueOnce({
			config: { register: 'back' },
		})
		await p.onReimportError()
		expect(p.config).toEqual({ register: 'back' })
		p.settingsStore.fetchSettings.mockResolvedValueOnce(null)
		await p.onReimportError()
		expect(p.config).toEqual({ register: 'back' })
	})

	it('saves the configuration, hands it to the page and confirms it', async () => {
		const g = context(GeneralTab)
		g.settingsStore.saveSettings.mockResolvedValueOnce({ register: 'saved' })
		await g.save({ register: 'x' })
		expect(g.$emit).toHaveBeenCalledWith('configChange', { register: 'saved' })
		expect([g.message, g.messageType, g.saving]).toEqual([
			'Configuration saved',
			'success',
			false,
		])
		g.settingsStore.saveSettings.mockResolvedValueOnce(null)
		g.message = ''
		await g.save({})
		expect(g.message).toBe('')
		expect(g.$emit).toHaveBeenCalledTimes(1)
	})

	it('reads the lead sources and request channels once a register is mapped', () => {
		const g = context(GeneralTab)
		GeneralTab.watch.isConfigured.handler.call(g, false)
		expect(g.leadSourcesStore.fetchSources).not.toHaveBeenCalled()
		GeneralTab.watch.isConfigured.handler.call(g, true)
		expect(g.leadSourcesStore.fetchSources).toHaveBeenCalledTimes(1)
		expect(g.requestChannelsStore.fetchChannels).toHaveBeenCalledTimes(1)
		expect(GeneralTab.watch.isConfigured.immediate).toBe(true)
	})

	it('passes tag changes to the lead source and request channel stores', async () => {
		const g = context(GeneralTab)
		await g.addLeadSource('fair')
		await g.removeLeadSource('id1')
		await g.renameLeadSource('id1', 'Fair')
		await g.addRequestChannel('chat')
		await g.removeRequestChannel('id2')
		await g.renameRequestChannel('id2', 'Chat')
		expect(g.leadSourcesStore.addSource).toHaveBeenCalledWith('fair')
		expect(g.leadSourcesStore.renameSource).toHaveBeenCalledWith('id1', 'Fair')
		expect(g.requestChannelsStore.removeChannel).toHaveBeenCalledWith('id2')
		expect(g.requestChannelsStore.renameChannel).toHaveBeenCalledWith(
			'id2',
			'Chat',
		)
		expect(g.leadSourceLabel('web')).toBeTruthy()
	})
})

describe('xWiki', () => {
	it('checks xWiki once, when the Koppelingen tab knows the viewer is an administrator', () => {
		const c = context(ConnectionsTab)
		c.testXwiki = vi.fn()
		const { handler, immediate } = ConnectionsTab.watch.isAdmin
		expect(immediate).toBe(true)
		handler.call(c, false)
		expect(c.testXwiki).not.toHaveBeenCalled()
		handler.call(c, true)
		handler.call(c, true)
		expect(c.testXwiki).toHaveBeenCalledTimes(1)
	})

	it('follows the configuration the page read', () => {
		const c = context(ConnectionsTab, {
			config: { xwiki_default_space: 'Docs', xwiki_cache_ttl: '60' },
		})
		expect([c.xwikiDefaultSpace, c.xwikiCacheTtl]).toEqual(['Docs', '60'])
		ConnectionsTab.watch.config.call(c, {})
		expect([c.xwikiDefaultSpace, c.xwikiCacheTtl]).toEqual(['', ''])
	})

	it('reports a reachable xWiki through the app', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => ({
				json: async () => ({ available: true, source: 'xwiki-app' }),
			})),
		)
		const c = context(ConnectionsTab)
		await c.testXwiki()
		expect(fetch.mock.calls[0][1].headers.requesttoken).toBe('tok')
		expect([
			c.xwikiAppInstalled,
			c.xwikiMessage,
			c.xwikiMessageType,
			c.testingXwiki,
		]).toEqual([true, 'xWiki connection successful.', 'success', false])
	})

	it('warns about an unreachable xWiki and reports a failed check', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => ({
				json: async () => ({ available: false, source: 'openregister' }),
			})),
		)
		const c = context(ConnectionsTab)
		await c.testXwiki()
		expect([c.xwikiAppInstalled, c.xwikiMessageType]).toEqual([false, 'warning'])
		expect(c.xwikiMessage).toContain('xWiki not reachable')
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => {
				throw new Error('offline')
			}),
		)
		await c.testXwiki()
		expect([c.xwikiMessage, c.xwikiMessageType]).toEqual(['offline', 'error'])
	})

	it('saves the trimmed space and a default cache time, then checks again', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => ({ json: async () => ({ available: true }) })),
		)
		const c = context(ConnectionsTab, {
			config: { xwiki_default_space: ' Docs ' },
		})
		c.settingsStore.saveSettings.mockResolvedValueOnce({ ok: 1 })
		await c.saveXwiki()
		expect(c.settingsStore.saveSettings).toHaveBeenCalledWith({
			xwiki_default_space: 'Docs',
			xwiki_cache_ttl: '300',
		})
		expect(c.$emit).toHaveBeenCalledWith('configChange', { ok: 1 })
		expect([c.xwikiMessage, c.savingXwiki]).toEqual([
			'xWiki connection successful.',
			false,
		])
		c.settingsStore.saveSettings.mockRejectedValueOnce({
			response: { data: { message: 'Bad URL' } },
		})
		await c.saveXwiki()
		expect([c.xwikiMessage, c.xwikiMessageType]).toEqual(['Bad URL', 'error'])
		c.settingsStore.saveSettings.mockRejectedValueOnce({})
		await c.saveXwiki()
		expect(c.xwikiMessage).toBe('Failed to save xWiki settings.')
	})
})

describe('tag usage', () => {
	it('counts the leads and requests that use a tag', async () => {
		const fetchSpy = vi.fn(async () => ({
			ok: true,
			json: async () => ({ total: 4 }),
		}))
		vi.stubGlobal('fetch', fetchSpy)
		const g = context(GeneralTab)
		expect(await g.checkLeadSourceUsage('web site')).toBe(4)
		expect(fetchSpy.mock.calls[0][0]).toContain(
			'/objects/r/lead?source=web%20site&_limit=1',
		)
		expect(await g.checkRequestChannelUsage('phone')).toBe(4)
		expect(fetchSpy.mock.calls[1][0]).toContain(
			'/objects/r/ticket?ticketType=request&channel=phone&_limit=1',
		)
	})

	it('counts zero for an unknown type, a refused read or no total', async () => {
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => ({ ok: false })),
		)
		const g = context(GeneralTab)
		expect(await g.countObjectsWithField('unknown', 'f', 'v')).toBe(0)
		expect(await g.checkLeadSourceUsage('web')).toBe(0)
		vi.stubGlobal(
			'fetch',
			vi.fn(async () => ({ ok: true, json: async () => ({}) })),
		)
		expect(await g.checkLeadSourceUsage('web')).toBe(0)
	})
})
