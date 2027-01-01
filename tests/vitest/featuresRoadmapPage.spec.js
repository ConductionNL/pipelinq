/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Features & roadmap page is the library's roadmap page, declared in the
 * manifest, and it links to the comparison on the public site.
 *
 * The help desk comparison left the app on 2026-10-07 for pipelinq.conduction.nl/compare
 * (Ruben: how an app compares belongs on its public site, for every app). A
 * removed surface must stay reachable, so this suite pins the link: the
 * manifest hands the library page the comparison in English and in Dutch, and
 * the label the library draws through the app's translations. Drawing the link,
 * its new tab and its language choice are CnFeaturesAndRoadmapPage's own,
 * tested in nextcloud-vue (pl4-roadmap-flow).
 *
 * @spec openspec/specs/features-roadmap/spec.md#requirement-the-page-must-link-to-the-comparison-on-the-public-site
 */

import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((p) => p.id === 'FeaturesRoadmap')

describe('the Features & roadmap page', () => {
	it('is the library roadmap page on /features-roadmap, not a custom component', () => {
		expect(page.type).toBe('roadmap')
		expect(page.route).toBe('/features-roadmap')
		expect(page.component).toBeUndefined()
		expect(
			existsSync(
				resolve(__dirname, '../../src/views/FeaturesRoadmapView.vue'),
			),
		).toBe(false)
	})

	it('links to the comparison on the public site, Dutch readers to the Dutch page', () => {
		expect(page.config.compareUrl).toEqual({
			default: 'https://pipelinq.conduction.nl/compare',
			nl: 'https://pipelinq.conduction.nl/nl/compare',
		})
	})

	it('labels the link in English and Dutch', () => {
		expect(page.config.compareLabel).toBe(
			'How pipelinq compares to other help desks',
		)
		expect(nl.translations[page.config.compareLabel]).toBe(
			'Hoe pipelinq zich verhoudt tot andere helpdesks',
		)
	})

	it('draws the board subtitle with the feature count, as PqRoadmap does', () => {
		expect(page.config.board.subtitle).toBe(
			'What Pipelinq does now and what is coming, {count} features',
		)
		expect(nl.translations[page.config.board.subtitle]).toBe(
			'Wat Pipelinq nu doet en wat eraan komt, {count} functies',
		)
	})
})
