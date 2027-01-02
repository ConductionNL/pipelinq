/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agent panel page is manifest config: a dashboard over the agent panel
 * endpoint, with the caller card, the open items as links, and the polling the
 * hand-written view did.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

import { describe, expect, it } from 'vitest'
import fragment from '../../src/manifest.d/85-kcc-agent-panel.json'

const page = fragment.pages.find((p) => p.id === 'KccAgentPanel')
const widget = (id) => page.config.widgets.find((w) => w.id === id)

describe('the KCC agent panel page', () => {
	it('is a dashboard on the same route, not a custom page', () => {
		expect(page.type).toBe('dashboard')
		expect(page.route).toBe('/kcc/agent-panel')
		expect(page.component).toBeUndefined()
	})

	it('reads the panel endpoint again every 5 seconds and on the refresh button', () => {
		expect(page.config.autoRefresh.intervalSeconds).toBe(5)
		expect(page.config.showRefresh).toBe(true)
	})

	it('shows the caller from panel.caller', () => {
		const caller = widget('kcc-caller').content
		expect(caller.endpointSource.url).toBe('/apps/pipelinq/api/kcc/agent-panel')
		expect(caller.valueField).toBe('panel.caller.name')
	})

	it('lists the open items from panel.items, each title linking to its address', () => {
		const items = widget('kcc-open-items').content
		expect(items.endpointSource.responsePath).toBe('panel.items')
		const title = items.columns.find((c) => c.key === 'title')
		expect(title.widget).toBe('link')
		expect(title.widgetProps.href).toBe('{href}')
		// The rows carry app paths (/apps/pipelinq/tickets/...): the link goes through
		// generateUrl so it keeps the web root and /index.php on instances without pretty URLs.
		expect(title.widgetProps.base).toBe('nextcloud')
	})
})
