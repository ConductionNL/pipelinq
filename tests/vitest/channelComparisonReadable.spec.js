// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Channel analytics' comparison table stays readable: the SLA percentages use
 * Nextcloud's text colours, and every channel the app knows reads as a word.
 *
 * THE FAILURE THIS GUARDS: the SLA column coloured its figures with
 * --color-success / --color-error, which on Nextcloud 34 are tints for grounds
 * and borders, so "0%" and "100%" were near-invisible; and a contact moment
 * logged as a visit showed the code "visit" (live pixel pass live-pipelinq-7,
 * 7 Dec 2026, /rapportage/channels).
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeAll, describe, expect, it } from 'vitest'
import { channelLabel } from '../../src/components/rapportage/reportSection.js'

const source = readFileSync(
	resolve(
		__dirname,
		'../../src/components/rapportage/ChannelComparisonSection.vue',
	),
	'utf8',
)

describe('channel comparison readability', () => {
	beforeAll(() => {
		// reportSection.js reads the app's global t(), as in the browser.
		globalThis.t ??= (app, text) => text
	})

	it('colours the SLA figures with the text variants', () => {
		const slaRules = source.match(/\.channel-comparison__sla--[a-z]+ \{[^}]*\}/g)
		expect(slaRules).toHaveLength(3)
		slaRules.forEach((rule) =>
			expect(rule).toMatch(
				/color: var\(--color-(success|warning|error)-text\)/,
			),
		)
	})

	it.each([
		['visit', 'Visit'],
		['sms', 'SMS'],
		['whatsapp', 'WhatsApp'],
		['web', 'Web form'],
		['portal', 'Online'],
		['telefoon', 'Phone'],
	])('names channel %s as %s', (code, label) => {
		expect(channelLabel(code)).toBe(label)
	})

	it('keeps a channel it does not know as its code', () => {
		expect(channelLabel('carrier-pigeon')).toBe('carrier-pigeon')
	})
})
