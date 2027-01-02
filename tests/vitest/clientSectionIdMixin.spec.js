// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * How a client detail section finds its client: its own `clientId` prop wins,
 * else the object id in the injected section context (a ref or a plain object).
 *
 * @spec exclude id-resolution plumbing shared with every client section, no behaviour of its own.
 */
import { describe, expect, it } from 'vitest'
import clientSectionIdMixin from '../../src/mixins/clientSectionIdMixin.js'

/**
 * The mixin's resolvedId computed, run over a stand-in component.
 *
 * @param {object} state The section's clientId prop and injected context.
 * @return {string} The resolved id.
 */
function resolvedIdOf(state) {
	return clientSectionIdMixin.computed.resolvedId.call(state)
}

describe('clientSectionIdMixin', () => {
	it('declares the clientId prop with an empty default and injects the section context', () => {
		expect(clientSectionIdMixin.props.clientId).toEqual({
			type: String,
			default: '',
		})
		expect(clientSectionIdMixin.inject.cnSectionContext).toEqual({
			default: null,
		})
	})

	it('prefers its own clientId over the section context', () => {
		expect(
			resolvedIdOf({
				clientId: 'own',
				cnSectionContext: { objectId: 'page' },
			}),
		).toBe('own')
	})

	it('falls back to the object id of a plain section context', () => {
		expect(
			resolvedIdOf({ clientId: '', cnSectionContext: { objectId: 'page' } }),
		).toBe('page')
	})

	it('reads the object id of a section context that is a ref', () => {
		expect(
			resolvedIdOf({
				clientId: '',
				cnSectionContext: { value: { objectId: 'from-ref' } },
			}),
		).toBe('from-ref')
	})

	it('is empty when neither the prop nor the context has an id', () => {
		expect(resolvedIdOf({ clientId: '', cnSectionContext: null })).toBe('')
		expect(resolvedIdOf({ clientId: '', cnSectionContext: {} })).toBe('')
	})
})
