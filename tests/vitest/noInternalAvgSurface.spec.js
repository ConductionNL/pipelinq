/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Pipelinq keeps no AVG case surface: the AVG cases live in OpenRegister's own
 * menu. No page, route, component or menu entry of the bundled manifest or its
 * fragments may name the former AVG pages, so no former AVG path renders a page.
 *
 * @spec openspec/specs/avg-or-seam-bindings/spec.md
 */

import { describe, expect, it } from 'vitest'
import bundledManifest from '../../src/manifest.json'

const modules = import.meta.glob('../../src/manifest.d/*.json', {
	eager: true,
	import: 'default',
})
const sources = [bundledManifest, ...Object.values(modules)]
const pages = sources.flatMap((source) => source.pages ?? [])
const menu = sources.flatMap((source) => source.menu ?? [])

const FORMER_AVG_PAGE = /^Avg(Requests|Intake|RequestDetail)$/
const FORMER_AVG_PATH = /^\/avg(\/|$)/i

describe('no internal AVG surface', () => {
	it('declares no former AVG page, component or route', () => {
		expect(pages.length).toBeGreaterThan(0)
		const found = pages
			.filter(
				(page) =>
					FORMER_AVG_PAGE.test(page.id ?? '')
					|| FORMER_AVG_PAGE.test(page.component ?? '')
					|| FORMER_AVG_PATH.test(page.route ?? ''),
			)
			.map((page) => page.id)
		expect(found).toEqual([])
	})

	it('has no menu entry for a former AVG page', () => {
		expect(menu.length).toBeGreaterThan(0)
		const found = menu
			.filter(
				(entry) =>
					FORMER_AVG_PAGE.test(entry.id ?? '')
					|| FORMER_AVG_PAGE.test(entry.route ?? '')
					|| FORMER_AVG_PATH.test(entry.href ?? '')
					|| FORMER_AVG_PATH.test(entry.route ?? ''),
			)
			.map((entry) => entry.id)
		expect(found).toEqual([])
	})

	it('matches the former pages it guards against', () => {
		const former = ['AvgRequests', 'AvgIntake', 'AvgRequestDetail']
		expect(former.every((name) => FORMER_AVG_PAGE.test(name))).toBe(true)
		expect(
			['/avg', '/avg/requests/7'].every((path) => FORMER_AVG_PATH.test(path)),
		).toBe(true)
		expect(FORMER_AVG_PATH.test('/average')).toBe(false)
	})
})
