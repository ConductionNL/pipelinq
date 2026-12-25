// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What an attendee of a campaign event gets (board PqEvent, "Wat een
 * deelnemer krijgt"): the confirmation names the event, its moment and venue,
 * the calendar file and the cancel link; the reminder line follows the event's
 * own reminder moment, else the spec's 24 hours; the cancelled page names the
 * event. The note stands first in the page's band, across the page.
 *
 * @spec openspec/specs/marketing-events-and-attendees/spec.md#requirement-attendees-get-a-confirmation-a-reminder-and-a-way-to-cancel-req-mev-003
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => 'en',
	translate: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_m, key) => String(vars[key])),
}))

const { default: EventParticipantViewSection } =
	await import('../../src/components/marketing/EventParticipantViewSection.vue')

const EVENT = {
	title: 'Informatieavond warmtenet Oost',
	startAt: '2026-11-12T19:30:00',
	venue: 'Wijkcentrum De Linde',
}

describe('EventParticipantViewSection', () => {
	it('previews the confirmation with the event, its venue, the calendar file and the cancel link', () => {
		const wrapper = mount(EventParticipantViewSection, {
			props: { event: EVENT },
		})
		const mail = wrapper
			.get('[data-testid="event-participant-confirmation"]')
			.text()
		expect(mail).toContain('Informatieavond warmtenet Oost')
		expect(mail).toContain('Thursday')
		expect(mail).toContain('Wijkcentrum De Linde')
		expect(mail).toContain('event.ics')
		expect(
			wrapper.get('[data-testid="event-participant-cancelled"]').text(),
		).toContain(
			'Your registration for Informatieavond warmtenet Oost is cancelled',
		)
	})

	it('names the reminder moment when the event has one, else 24 hours before', () => {
		const without = mount(EventParticipantViewSection, {
			props: { event: EVENT },
		})
		expect(
			without.get('[data-testid="event-participant-reminder"]').text(),
		).toContain('24 hours before the start')
		const withMoment = mount(EventParticipantViewSection, {
			props: { event: { ...EVENT, reminderAt: '2026-11-10T18:00:00' } },
		})
		expect(
			withMoment.get('[data-testid="event-participant-reminder"]').text(),
		).toContain('Tuesday')
	})

	it('stands first in the event page band, across the page', () => {
		const manifest = JSON.parse(
			readFileSync(
				resolve(__dirname, '../../src/manifest.d/78-campaign-events.json'),
				'utf8',
			),
		)
		const page = manifest.pages.find((p) => p.route === '/campaign-events/:id')
		expect(page.config.band[0]).toEqual({
			widgetId: 'event-participant-view',
			span: 12,
			chrome: 'bare',
		})
		expect(
			page.config.widgets.find((w) => w.id === 'event-participant-view').type,
		).toBe('EventParticipantViewWidget')
	})
})
