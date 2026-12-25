// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mailing list's public pages card (board PqMailingList, "Openbare
 * pagina's van deze lijst"): four still previews in the order a reader meets
 * them, the confirmed and unsubscribe pages naming the list, the expired page
 * naming none, and the side column of the list page carrying the card.
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-the-preference-centre-shows-and-saves-a-subscribers-lists
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_m, key) => String(vars[key])),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => `/index.php${url}` }))

const { default: ListPublicPagesSection } =
	await import('../../src/components/marketing/ListPublicPagesSection.vue')

describe('ListPublicPagesSection', () => {
	it('shows the four public pages, naming the list where the page does', () => {
		const wrapper = mount(ListPublicPagesSection, {
			props: { listName: 'Nieuwsbrief ondernemers Zuiddrecht' },
		})
		const ids = wrapper
			.findAll('.list-pages__frame')
			.map((frame) => frame.attributes('data-testid'))
		expect(ids).toEqual([
			'list-public-page-check-mail',
			'list-public-page-confirmed',
			'list-public-page-unsubscribe',
			'list-public-page-expired',
		])
		expect(
			wrapper.get('[data-testid="list-public-page-confirmed"]').text(),
		).toContain('Nieuwsbrief ondernemers Zuiddrecht')
		expect(
			wrapper.get('[data-testid="list-public-page-unsubscribe"]').text(),
		).toContain('Unsubscribe from Nieuwsbrief ondernemers Zuiddrecht')
		expect(
			wrapper
				.get('[data-testid="list-public-page-unsubscribe"]')
				.findAll('.list-pages__button'),
		).toHaveLength(2)
		expect(
			wrapper.get('[data-testid="list-public-page-expired"]').text(),
		).not.toContain('Nieuwsbrief')
	})

	it('reads "this list" while the record has no name yet', () => {
		const wrapper = mount(ListPublicPagesSection)
		expect(
			wrapper.get('[data-testid="list-public-page-unsubscribe"]').text(),
		).toContain('Unsubscribe from this list')
	})

	it('sits last in the side column of the mailing list page', () => {
		const manifest = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../src/manifest.d/76-marketing-lists.json'),
				'utf8',
			),
		)
		const page = manifest.pages.find((p) => p.id === 'MailingListDetail')
		expect(page.config.sideColumn.at(-1)).toBe('list-public-pages')
		const widget = page.config.widgets.find((w) => w.id === 'list-public-pages')
		expect(widget.type).toBe('ListPublicPagesWidget')
	})
})
