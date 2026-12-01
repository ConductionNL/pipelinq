// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The ticket page shows suggested agents for a request, never on a contact
 * moment: a call is handled by whoever takes it.
 *
 * @spec openspec/changes/routing-suggestions-not-on-calls/specs/skill-routing/spec.md
 */

import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const section = manifest.pages
	.flatMap((page) => page.config?.bodyWidgets ?? [])
	.find((widget) => widget.id === 'routing-suggestions')

describe('routing suggestions on the ticket page', () => {
	it('hides on a contact moment and shows on a request', () => {
		expect(evaluateVisibleWhenLocal(section.visibleWhen, { ticketType: 'interaction' })).toBe(false)
		expect(evaluateVisibleWhenLocal(section.visibleWhen, { ticketType: 'request' })).toBe(true)
		expect(evaluateVisibleWhenLocal(section.visibleWhen, {})).toBe(true)
	})
})
