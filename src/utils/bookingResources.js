/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * The resources a booking's assignments name, read for display. The booking
 * detail section and the assignments table both show assigned resources by
 * name; they keep different entries per resource, so the caller says what to
 * keep.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

/**
 * The booking's resource assignments, or an empty list.
 *
 * @param {object} booking The booking.
 * @return {Array<object>} Its resourceAssignments.
 */
export function bookingAssignments(booking) {
	return Array.isArray(booking?.resourceAssignments)
		? booking.resourceAssignments
		: []
}

/**
 * Read every resource the assignments name that the lookup does not hold
 * yet, once per id, handing each one that has a name to `onRead` as soon as
 * it is in. A resource that cannot be read, or has no name, is skipped.
 *
 * @param {object} objectStore The store with fetchObject(type, id).
 * @param {Array<object>} assignments The assignment rows.
 * @param {object} lookup What is known already, by resource id.
 * @param {(id: string, resource: object) => void} onRead Called for each resource read.
 * @return {Promise<void>} Resolves once every new resource was read.
 */
export async function readAssignedResources(
	objectStore,
	assignments,
	lookup,
	onRead,
) {
	// A booking has one assignment row per step, so a resource recurs.
	const ids = [
		...new Set(assignments.map((a) => a?.resourceId).filter(Boolean)),
	].filter((id) => !lookup[id])
	for (const id of ids) {
		const resource = await objectStore.fetchObject('appointmentResource', id)
		if (resource?.name) {
			onRead(id, resource)
		}
	}
}
