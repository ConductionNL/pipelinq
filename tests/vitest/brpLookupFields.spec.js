// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The BSN, reason and purpose-binding trio both BRP lookup dialogs share: the
 * values shown, one update per field, the options by their BRP value, and the
 * data-testids built from the prefix.
 *
 * @spec openspec/specs/brp-lookup/spec.md#requirement-a-brp-lookup-can-verify-a-clients-identity
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text) => text,
}))

const {
	default: BrpLookupFields,
	DEFAULT_BINDING,
	DEFAULT_REASON,
} = await import('../../src/components/BrpLookupFields.vue')

const at = (w, id) => w.find(`[data-testid="x-${id}"]`)

/**
 * @param {object} props Extra props.
 * @return {object} The mounted fields.
 */
function mountIt(props = {}) {
	return mount(BrpLookupFields, {
		props: { testidPrefix: 'x', ...props },
	})
}

describe('BrpLookupFields', () => {
	it('starts on the regular reason and the public-task binding', () => {
		const w = mountIt()
		expect(DEFAULT_REASON).toBe('Reguliere verzoekbehandeling')
		expect(DEFAULT_BINDING).toBe('Publieke taak — Wet BRP art. 3.3')
		expect(at(w, 'bsn').element.value).toBe('')
		expect(at(w, 'reason').element.value).toBe(DEFAULT_REASON)
		expect(at(w, 'binding').element.value).toBe(DEFAULT_BINDING)
	})

	it('shows the values the parent owns', () => {
		const w = mountIt({
			bsn: '999994001',
			verzoekreden: 'Overig',
			purposeBinding: 'AVG art. 6 lid 1 sub e',
		})
		expect(at(w, 'bsn').element.value).toBe('999994001')
		expect(at(w, 'reason').element.value).toBe('Overig')
		expect(at(w, 'binding').element.value).toBe('AVG art. 6 lid 1 sub e')
	})

	it('emits one update per field and keeps no value of its own', async () => {
		const w = mountIt()
		await at(w, 'bsn').setValue('123')
		await at(w, 'reason').setValue('Behandeling AVG-inzageverzoek art. 15')
		await at(w, 'binding').setValue('Overig')
		expect(w.emitted('update:bsn')).toEqual([['123']])
		expect(w.emitted('update:verzoekreden')).toEqual([
			['Behandeling AVG-inzageverzoek art. 15'],
		])
		expect(w.emitted('update:purposeBinding')).toEqual([['Overig']])
	})

	it('offers the reasons and bindings by BRP value with readable labels', () => {
		const w = mountIt()
		const options = (id) =>
			at(w, id)
				.findAll('option')
				.map((o) => [o.element.value, o.text()])
		expect(options('reason')).toEqual([
			[DEFAULT_REASON, 'Regular request handling'],
			[
				'Behandeling AVG-inzageverzoek art. 15',
				'Handling GDPR access request art. 15',
			],
			['Overig', 'Other'],
		])
		expect(options('binding')).toEqual([
			[DEFAULT_BINDING, 'Public task: Wet BRP art. 3.3'],
			['AVG art. 6 lid 1 sub e', 'GDPR art. 6(1)(e) (public task)'],
			['Overig', 'Other'],
		])
	})

	it('labels the fields and limits the BSN to nine characters', () => {
		const w = mountIt()
		expect(w.findAll('label').map((l) => l.find('span').text())).toEqual([
			'BSN',
			'Reason',
			'Purpose binding',
		])
		expect(at(w, 'bsn').attributes('maxlength')).toBe('9')
		expect(at(w, 'bsn').attributes('inputmode')).toBe('numeric')
	})

	it('falls back to the brp-lookup testid prefix', () => {
		const w = mount(BrpLookupFields)
		expect(w.find('[data-testid="brp-lookup-bsn"]').exists()).toBe(true)
		expect(w.find('[data-testid="brp-lookup-reason"]').exists()).toBe(true)
		expect(w.find('[data-testid="brp-lookup-binding"]').exists()).toBe(true)
	})
})
