/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Mijn werk as board PqMyWork draws its lists: a rule under each list's
 * header, the kind pills in the board's tones (Opvolging violet, Lead
 * teal), a chevron at the end of every bucket row, the priority as words in
 * its tone beside the kind pill, and "Show completed" as a checkbox in the
 * lens bar.
 *
 * @spec openspec/specs/my-work/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)
const config = manifest.pages.find((page) => page.id === 'MyWork').config
const widget = (id) => config.widgets.find((entry) => entry.id === id)
const BUCKETS = ['my-answer-today', 'my-waiting-on-me', 'my-waiting-on-customer']

describe('Mijn werk lists as the board draws them', () => {
	it('rules each bucket list under its header', () => {
		BUCKETS.forEach((id) => expect(widget(id).content.ruleAbove).toBe(true))
	})

	it('draws a follow-up violet and a lead teal in every list', () => {
		;[...BUCKETS, 'my-items-phone'].forEach((id) => {
			expect(widget(id).content.pill.colorMap).toMatchObject({
				lead: 'teal',
				task: 'purple',
			})
		})
	})

	it('ends every bucket row with the chevron', () => {
		BUCKETS.forEach((id) => expect(widget(id).content.chevron).toBe(true))
	})

	it('reads the priority as words in its tone, not a pill', () => {
		BUCKETS.forEach((id) => {
			const priority = widget(id).content.badges.find(
				(badge) => badge.field === 'priority',
			)
			expect(priority.look).toBe('text')
		})
	})

	it('hides a group without items: each bucket list shows only when its bucket holds one', () => {
		BUCKETS.forEach((id) => {
			const bucket = id.replace(/^my-/, '')
			expect(widget(id).visibleWhen).toEqual({
				endpoint: widget(id).content.endpointSource.url,
				field: `buckets.${bucket}`,
				op: 'notEmpty',
			})
			expect(widget(id).content.endpointSource.responsePath).toBe(
				`buckets.${bucket}`,
			)
		})
	})

	it('reads the list the group shows for its condition, so the list is read once', () => {
		BUCKETS.forEach((id) => {
			expect(widget(id).visibleWhen.endpoint).toBe(
				widget(id).content.endpointSource.url,
			)
			expect(widget(id).visibleWhen.endpoint).toContain(
				'scope=@workspace.scope&member=@workspace.member',
			)
		})
	})

	it('names the three groups and their hints in the board order', () => {
		expect(
			BUCKETS.map((id) => [widget(id).title, widget(id).content.headerNote]),
		).toEqual([
			['Answer today', 'deadline is today or has passed'],
			['Waiting on me', 'the customer has replied'],
			['Waiting on the customer', 'nothing to do until they reply'],
		])
	})

	it('draws Show completed as a checkbox', () => {
		const toggle = widget('my-lens').content.controls.find(
			(control) => control.style === 'toggle',
		)
		expect(toggle.control).toBe('checkbox')
	})
})
