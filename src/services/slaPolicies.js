// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The SLA policies in words, for the SLA-beleid section on the admin page
 * (board PqAdmin): durations as working hours or days, escalation steps as
 * who is told at which share of the target, and the changes between two
 * versions of a policy, the same way the server records them in the
 * policy's history (lib/Service/Sla/SlaPolicyHistory.php).
 *
 * @module services/slaPolicies
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */

/** Calendars whose durations count working time. */
const BUSINESS_CALENDARS = ['business-hours', 'extended-business-hours']

/** The units a duration is edited in, smallest first. */
export const DURATION_UNITS = ['minutes', 'hours', 'days', 'weeks']

/**
 * An ISO 8601 duration of one unit as amount and unit.
 *
 * @param {string} iso The duration, e.g. PT4H, P1D, P4W.
 * @return {{amount: number, unit: string}|null} The parts, or null when it is not one unit.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function parseDuration(iso) {
	const match = /^P(?:(\d+)W|(\d+)D|T(\d+)H|T(\d+)M)$/.exec(String(iso || ''))
	if (!match) {
		return null
	}
	const index = [1, 2, 3, 4].find((i) => match[i] !== undefined)
	const unit = { 1: 'weeks', 2: 'days', 3: 'hours', 4: 'minutes' }[index]
	return { amount: Number(match[index]), unit }
}

/**
 * The ISO 8601 duration of an amount in a unit.
 *
 * @param {number} amount A whole positive amount.
 * @param {string} unit One of DURATION_UNITS.
 * @return {string} The duration, e.g. PT32H.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function toDuration(amount, unit) {
	const n = Math.round(Number(amount))
	return (
		{ weeks: `P${n}W`, days: `P${n}D`, hours: `PT${n}H`, minutes: `PT${n}M` }[
			unit
		] || `PT${n}H`
	)
}

// A duration's words per unit under a business calendar.
const WORKING_DURATION_WORDS = new Map([
	[
		'hours',
		(amount) => n('pipelinq', '%n working hour', '%n working hours', amount),
	],
	['days', (amount) => n('pipelinq', '%n working day', '%n working days', amount)],
])

// A duration's words per unit otherwise.
const DURATION_WORDS = new Map([
	['hours', (amount) => n('pipelinq', '%n hour', '%n hours', amount)],
	['days', (amount) => n('pipelinq', '%n day', '%n days', amount)],
	['weeks', (amount) => n('pipelinq', '%n week', '%n weeks', amount)],
	['minutes', (amount) => n('pipelinq', '%n minute', '%n minutes', amount)],
])

/**
 * A duration in words: working hours or days under a business calendar,
 * otherwise hours, days, weeks or minutes. A duration that is not one unit
 * shows as written.
 *
 * @param {string} iso The duration.
 * @param {string} calendar The target's calendar.
 * @return {string} The words, or '' without a duration.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function durationLabel(iso, calendar) {
	if (!iso) {
		return ''
	}
	const parts = parseDuration(iso)
	if (parts === null) {
		return String(iso)
	}
	const { amount, unit } = parts
	const working = BUSINESS_CALENDARS.includes(calendar)
	const words =
		(working && WORKING_DURATION_WORDS.get(unit))
		|| DURATION_WORDS.get(unit)
		|| DURATION_WORDS.get('minutes')
	return words(amount)
}

/**
 * The policy's target of the first kind found.
 *
 * @param {object} policy The policy.
 * @param {string[]} kinds The kinds, in order of preference.
 * @return {object|null} The target.
 */
function targetOf(policy, kinds) {
	const targets = Array.isArray(policy?.targets) ? policy.targets : []
	for (const kind of kinds) {
		const target = targets.find((item) => item?.kind === kind)
		if (target) {
			return target
		}
	}
	return null
}

/** The target kinds the Reactie column reads, first response first. */
export const REACTION_KINDS = ['firstResponse', 'acknowledgement']

/**
 * The reaction target: first response, else acknowledgement.
 *
 * @param {object} policy The policy.
 * @return {object|null} The target.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function reactionTarget(policy) {
	return targetOf(policy, REACTION_KINDS)
}

/**
 * The resolution target.
 *
 * @param {object} policy The policy.
 * @return {object|null} The target.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function resolutionTarget(policy) {
	return targetOf(policy, ['resolution'])
}

/**
 * Who an escalation step tells, in words.
 *
 * @param {string} notify The step's notify value.
 * @return {string} The label.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function notifyLabel(notify) {
	const labels = {
		assignee: t('pipelinq', 'handler'),
		'team-lead': t('pipelinq', 'team lead'),
		manager: t('pipelinq', 'manager'),
		director: t('pipelinq', 'director'),
		customer: t('pipelinq', 'customer'),
		webhook: t('pipelinq', 'webhook'),
	}
	return labels[notify] || String(notify || '')
}

/**
 * One escalation step in words: "team lead at 80%".
 *
 * @param {string} notify Who is told.
 * @param {number|string} triggerAt The share of the target, 0.8 = 80%.
 * @return {string} The words.
 */
function stepLabel(notify, triggerAt) {
	return t('pipelinq', '{who} at {percent}%', {
		who: notifyLabel(notify),
		percent: Math.round(Number(triggerAt) * 100),
	})
}

/**
 * The escalation chain in words: "team lead at 50%, manager at 80%".
 *
 * @param {Array} chain The policy's escalationChain.
 * @return {string} The words, or a dash without steps.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function escalationLabel(chain) {
	const steps = (Array.isArray(chain) ? chain : []).filter((step) => step?.notify)
	if (steps.length === 0) {
		return t('pipelinq', 'None')
	}
	return steps.map((step) => stepLabel(step.notify, step.triggerAt)).join(', ')
}

/**
 * A copy of the policy with new reaction and resolution durations. A missing
 * target is added on the calendar of the other one (business hours without).
 *
 * @param {object} policy The policy.
 * @param {{reaction: string, resolution: string}} durations The new durations.
 * @return {object} The changed policy.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function withDurations(policy, durations) {
	const copy = JSON.parse(JSON.stringify(policy || {}))
	copy.targets = Array.isArray(copy.targets) ? copy.targets : []
	const calendar =
		(reactionTarget(copy) || resolutionTarget(copy))?.calendar
		|| 'business-hours'
	const set = (target, kind, duration) => {
		if (!duration) {
			return
		}
		if (target) {
			target.duration = duration
		} else {
			copy.targets.push({ kind, duration, calendar })
		}
	}
	set(reactionTarget(copy), 'firstResponse', durations.reaction)
	set(resolutionTarget(copy), 'resolution', durations.resolution)
	return copy
}

/**
 * The durations by kind, and the steps as notify@triggerAt.
 *
 * @param {object} policy The policy.
 * @return {{targets: object, steps: string[]}} The parts compared.
 */
function comparable(policy) {
	const targets = {}
	for (const target of Array.isArray(policy?.targets) ? policy.targets : []) {
		if (target?.kind) {
			targets[target.kind] = String(target.duration ?? '')
		}
	}
	const steps = (
		Array.isArray(policy?.escalationChain) ? policy.escalationChain : []
	)
		.filter((step) => step?.notify)
		.map((step) => `${step.notify}@${step.triggerAt ?? ''}`)
	return { targets, steps }
}

/**
 * What changed between two versions of a policy, as the server records it:
 * the name, each target's duration by kind, and each escalation step added
 * or removed.
 *
 * @param {object} before The stored policy.
 * @param {object} after The changed policy.
 * @return {Array<{field: string, from: string, to: string}>} The changes.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */
export function policyChanges(before, after) {
	const changes = []
	const oldName = String(before?.name ?? '')
	const newName = String(after?.name ?? oldName)
	if (oldName !== newName) {
		changes.push({ field: 'name', from: oldName, to: newName })
	}
	const old = comparable(before)
	const now = comparable(after)
	return [
		...changes,
		...targetChanges(old.targets, now.targets),
		...stepChanges(old.steps, now.steps),
	]
}

/**
 * Each target kind whose duration differs between two versions.
 *
 * @param {object} oldTargets Duration per kind, before.
 * @param {object} newTargets Duration per kind, after.
 * @return {Array<{field: string, from: string, to: string}>} The changes.
 */
function targetChanges(oldTargets, newTargets) {
	const kinds = new Set([...Object.keys(oldTargets), ...Object.keys(newTargets)])
	return [...kinds]
		.map((kind) => ({
			field: kind,
			from: oldTargets[kind] ?? '',
			to: newTargets[kind] ?? '',
		}))
		.filter((change) => change.from !== change.to)
}

/**
 * The escalation steps removed, then the ones added.
 *
 * @param {Array<string>} oldSteps The steps before.
 * @param {Array<string>} newSteps The steps after.
 * @return {Array<{field: string, from: string, to: string}>} The changes.
 */
function stepChanges(oldSteps, newSteps) {
	const removed = oldSteps
		.filter((step) => !newSteps.includes(step))
		.map((step) => ({ field: 'escalation', from: step, to: '' }))
	const added = newSteps
		.filter((step) => !oldSteps.includes(step))
		.map((step) => ({ field: 'escalation', from: '', to: step }))
	return [...removed, ...added]
}

/**
 * What a target kind is called in a sentence.
 *
 * @param {string} field The kind.
 * @return {string} The words.
 */
function fieldLabel(field) {
	const labels = {
		acknowledgement: t('pipelinq', 'acknowledgement'),
		firstResponse: t('pipelinq', 'reaction'),
		resolution: t('pipelinq', 'resolution'),
		callback: t('pipelinq', 'callback'),
	}
	return labels[field] || String(field)
}

/**
 * One recorded change in words: "resolution from 40 working hours to 32
 * working hours", "team lead at 80% added".
 *
 * @param {{field: string, from: string, to: string}} change The change.
 * @param {string} calendar The calendar its durations count in.
 * @return {string} The words.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function changeLabel(change, calendar) {
	if (change.field === 'name') {
		return nameChangeLabel(change)
	}
	if (change.field === 'escalation') {
		return escalationChangeLabel(change)
	}
	return durationChangeLabel(change, calendar)
}

/**
 * A change of the policy's name in words. A policy saved for the first time
 * has no previous name: it was created.
 *
 * @param {{from: string, to: string}} change The change.
 * @return {string} The words.
 */
function nameChangeLabel(change) {
	return change.from
		? t('pipelinq', 'renamed from {from}', { from: change.from })
		: t('pipelinq', 'created')
}

/**
 * An escalation step added or removed, in words.
 *
 * @param {{from: string, to: string}} change The change.
 * @return {string} The words.
 */
function escalationChangeLabel(change) {
	const [notify, triggerAt] = String(change.to || change.from).split('@')
	const step = stepLabel(notify, triggerAt)
	return change.to
		? t('pipelinq', 'escalation to {step} added', { step })
		: t('pipelinq', 'escalation to {step} removed', { step })
}

/**
 * A target's duration set, removed or changed, in words.
 *
 * @param {{field: string, from: string, to: string}} change The change.
 * @param {string} calendar The calendar its durations count in.
 * @return {string} The words.
 */
function durationChangeLabel(change, calendar) {
	const what = fieldLabel(change.field)
	if (!change.from) {
		return t('pipelinq', '{what} set to {to}', {
			what,
			to: durationLabel(change.to, calendar),
		})
	}
	if (!change.to) {
		return t('pipelinq', '{what} removed', { what })
	}
	return t('pipelinq', '{what} from {from} to {to}', {
		what,
		from: fromAmount(change, calendar),
		to: durationLabel(change.to, calendar),
	})
}

/**
 * The old duration of a change. Two durations in the same unit name it once:
 * "from 40 to 32 working hours" (board PqAdmin).
 *
 * @param {{from: string, to: string}} change The change.
 * @param {string} calendar The calendar its durations count in.
 * @return {string} The old duration.
 */
function fromAmount(change, calendar) {
	const before = parseDuration(change.from)
	const after = parseDuration(change.to)
	if (before !== null && after !== null && before.unit === after.unit) {
		return String(before.amount)
	}
	return durationLabel(change.from, calendar)
}

/**
 * A policy's change in one line: "Standaard: resolution from 40 working
 * hours to 32 working hours".
 *
 * @param {string} name The policy name.
 * @param {Array} changes The changes.
 * @param {string} calendar The calendar its durations count in.
 * @return {string} The line.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function changeSummary(name, changes, calendar) {
	const words = (Array.isArray(changes) ? changes : []).map((change) =>
		changeLabel(change, calendar),
	)
	if (words.length === 0) {
		return t('pipelinq', '{name}: saved without changes', { name })
	}
	return `${name}: ${words.join(', ')}`
}

/**
 * The history of every policy as one list, newest first.
 *
 * @param {Array} policies The policies.
 * @return {Array<{key: string, at: string, actorName: string, justification: string, summary: string}>} The entries.
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */
export function historyEntries(policies) {
	const entries = []
	for (const policy of Array.isArray(policies) ? policies : []) {
		const calendar =
			(resolutionTarget(policy) || reactionTarget(policy))?.calendar || ''
		const history = Array.isArray(policy?.history) ? policy.history : []
		history.forEach((entry, index) => {
			if (!entry || typeof entry !== 'object') {
				return
			}
			entries.push({
				key: `${policy.id || policy.name}-${index}`,
				at: String(entry.at || ''),
				actorName: String(entry.actorName || entry.actor || ''),
				justification: String(entry.justification || ''),
				summary: changeSummary(
					String(policy.name || ''),
					entry.changes,
					calendar,
				),
			})
		})
	}
	return entries.sort((a, b) => b.at.localeCompare(a.at))
}
