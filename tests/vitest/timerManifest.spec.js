// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A browser reads only the first manifest link of a page, and Nextcloud's
 * theming app already puts one there, so the timer points that link at its
 * own manifest while it is open and puts it back after.
 *
 * @spec openspec/changes/archive/2026-11-30-time-entry-mobile-offline/tasks.md#task-2.3
 */

import { afterEach, describe, expect, it } from 'vitest'
import { pointManifestAtTimer } from '../../src/services/timerManifest.js'

const TIMER = '/apps/pipelinq/img/manifest.webmanifest'
const manifests = () => [...document.head.querySelectorAll('link[rel="manifest"]')]

afterEach(() => manifests().forEach((link) => link.remove()))

describe('pointManifestAtTimer', () => {
	it("repoints the page's first manifest link and restores it with its crossorigin", () => {
		const theming = document.createElement('link')
		theming.rel = 'manifest'
		theming.href = '/apps/theming/manifest/pipelinq'
		theming.setAttribute('crossorigin', 'use-credentials')
		document.head.appendChild(theming)

		const restore = pointManifestAtTimer(TIMER)
		expect(manifests()).toHaveLength(1)
		expect(manifests()[0].getAttribute('href')).toBe(TIMER)
		expect(manifests()[0].hasAttribute('crossorigin')).toBe(false)

		restore()
		expect(manifests()[0].getAttribute('href')).toBe(
			'/apps/theming/manifest/pipelinq',
		)
		expect(manifests()[0].getAttribute('crossorigin')).toBe('use-credentials')
	})

	it('adds a manifest link where the page has none, and removes it again', () => {
		const restore = pointManifestAtTimer(TIMER)
		expect(manifests().map((link) => link.getAttribute('href'))).toEqual([TIMER])

		restore()
		expect(manifests()).toHaveLength(0)
	})
})
