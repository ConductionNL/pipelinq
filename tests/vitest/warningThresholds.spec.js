/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board PqAdmin, Algemeen, Waarschuwingsdrempels: the pipeline value drop
 * threshold is a declared settings section, saved in the app config,
 * mounted for administrators only, with the notification it sends shown
 * beside it.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import en from '../../l10n/source/en.json'
import nl from '../../l10n/source/nl.json'
import sections from '../../src/views/settings/adminSections.json'
import { adminPageSource } from './support/adminPageSource.js'

const settingsPage = adminPageSource()
const settingsService = readFileSync(
	resolve(__dirname, '../../lib/Service/SettingsService.php'),
	'utf8',
)
const section = sections.warningThresholds
const field = section.fields.find((f) => f.key === 'alert_pipeline_drop_percent')

describe('warning thresholds section', () => {
	it('holds the drop threshold as a whole percentage from 1 to 100, saved in the app config', () => {
		expect(section.valuesPath).toBe('config')
		expect(section.url).toBeUndefined()
		expect(field).toMatchObject({
			type: 'number',
			min: 1,
			max: 100,
			integer: true,
		})
		expect(field.required).toBeFalsy()
	})

	it('accepts empty and 1 to 100, and refuses the rest, as the server does', () => {
		const pattern = new RegExp(field.pattern)
		for (const ok of ['', '1', '20', '99', '100']) {
			expect(pattern.test(ok), ok).toBe(true)
		}
		for (const bad of ['0', '101', '2.5', 'abc']) {
			expect(pattern.test(bad), bad).toBe(false)
		}
		expect(field.patternMessage).toBe(
			'Enter a number from 1 to 100, or leave it empty',
		)
	})

	it('shows how the notification reads, in the board words for Dutch', () => {
		const note = section.fields.find((f) => f.type === 'note')
		expect(note.label).toBe('How the notification reads')
		expect(nl.translations[note.text]).toBe(
			'Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro).',
		)
		expect(nl.translations[section.name]).toBe('Waarschuwingsdrempels')
		expect(nl.translations[field.label]).toBe(
			'Daling pijplijnwaarde dag op dag (%)',
		)
	})

	it('translates every string it shows', () => {
		const strings = [
			section.name,
			section.description,
			section.saveLabel,
			field.label,
			field.hint,
			field.patternMessage,
			...section.fields
				.filter((f) => f.type === 'note')
				.flatMap((f) => [f.label, f.text]),
		]
		for (const text of strings) {
			expect(en.translations[text], text).toBe(text)
			expect(nl.translations[text], text).toBeTruthy()
		}
	})

	it('has an empty default, so no alert is sent until an admin sets a threshold', () => {
		expect(settingsService).toMatch(/PipelineValueDropAlert::CONFIG_KEY => ''/)
	})

	it('is mounted on the admin page for administrators only', () => {
		expect(settingsPage).toMatch(
			/v-if="isAdmin"\s+v-bind="sections\.warningThresholds"/,
		)
	})
})
