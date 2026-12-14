// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
//
// The signed-in user's personal booking link (lib/Controller/BookingLinkController.php).
//
// @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const url = () => generateUrl('/apps/pipelinq/api/booking-link')

/**
 * The signed-in user's link, made on first read.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @return {Promise<{token: string, pageUrl: string, slotsUrl: string}>} The link.
 */
export async function fetchBookingLink() {
	const { data } = await axios.get(url())
	return data
}

/**
 * Switch the signed-in user's link off; the old link stops working.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @return {Promise<void>} Resolves once it is off.
 */
export async function revokeBookingLink() {
	await axios.delete(url())
}

/**
 * What the other person can choose behind the signed-in user's link.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @return {Promise<{duration: number, window: string, how: string}>} The choices.
 */
export async function fetchBookingLinkChoices() {
	const { data } = await axios.get(url() + '/choices')
	return data
}

/**
 * Save what the other person can choose: `duration` (15, 30 or 60), `window` and/or `how`.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @param {{duration?: number, window?: string, how?: string}} choices The choices to change.
 * @return {Promise<{duration: number, window: string, how: string}>} All choices after saving.
 */
export async function saveBookingLinkChoices(choices) {
	const { data } = await axios.put(url() + '/choices', choices)
	return data
}

/**
 * The appointments booked through the signed-in user's link, the latest first.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @return {Promise<Array<{start: string, end: string, name: string, channel: string, subject: string}>>} The bookings.
 */
export async function fetchBookedThroughLink() {
	const { data } = await axios.get(url() + '/bookings')
	return Array.isArray(data?.results) ? data.results : []
}

/**
 * A mailto: address that sends the link, ready for the user's mail program.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 * @param {string} pageUrl The link.
 * @param {string} subject The mail's subject.
 * @param {string} body The mail's text before the link.
 * @return {string} The mailto: address.
 */
export function mailtoFor(pageUrl, subject, body) {
	return (
		'mailto:?subject='
		+ encodeURIComponent(subject)
		+ '&body='
		+ encodeURIComponent(body + '\n\n' + pageUrl)
	)
}
