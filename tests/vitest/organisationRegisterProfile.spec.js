// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * An organisation client carries OpenRegister's registered-organisation party
 * profile under its names and types, and the organisation page is an instance
 * of the library's cn:organisation-detail that adds only pipelinq's own parts.
 *
 * @spec openspec/changes/organisation-register-profile-adoption/specs/organisation-page/spec.md
 */

import { describe, expect, it } from 'vitest'
import profile from '../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzz-organisation-register-profile.json'
import page from '../../src/manifest.d/90-organisation-page.json'
import manifest from '../../src/manifest.json'

const PROFILE_TYPES = {
	legalStatus: 'string',
	statutoryName: 'string',
	statutorySeat: 'string',
	incorporatedOn: 'string',
	registeredOn: 'string',
	deregisteredOn: 'string',
	financialYearEnd: 'string',
	employees: 'integer',
	activityCodes: 'array',
	establishments: 'array',
	officers: 'array',
	beneficialOwners: 'array',
	relatedOrganisations: 'array',
}

describe('client carries the registered-organisation profile', () => {
	const client = profile.components.schemas.client

	it('declares every profile property with its type, none required', () => {
		for (const [name, type] of Object.entries(PROFILE_TYPES)) {
			expect(client.properties[name].type, name).toBe(type)
		}
		expect(client.required).toBeUndefined()
		expect(Object.keys(client.properties.officers.items.properties)).toEqual([
			'name',
			'partyRef',
			'role',
			'authority',
			'since',
			'until',
			'birthDate',
			'residence',
		])
	})

	it('moves the client to a version after the last client fragment', () => {
		expect(client.version).toBe('1.10.0')
	})
})

describe('OrganisationDetail', () => {
	const instance = page.pageInstances[0]

	it('instantiates the library organisation page over the client', () => {
		expect(instance.templateRef).toBe('cn:organisation-detail')
		expect(instance.register).toBe('pipelinq')
		expect(instance.schema).toBe('client')
		expect(instance.params.id).toBe('OrganisationDetail')
		expect(instance.params.route).toBe('/organisations/:id')
		expect(instance.params.identifierField).toBe('kvkNumber')
	})

	it('adds only the contact moments, as a side card and a tab', () => {
		expect(instance.params.widgets.map((widget) => widget.id)).toEqual([
			'org-contact-moments',
		])
		expect(instance.params.sideCards).toEqual(['org-contact-moments'])
		expect(instance.params.tabs.map((tab) => tab.widgetId)).toEqual([
			'org-contact-moments',
		])
	})

	it('is reached from the client page of an organisation', () => {
		const client = manifest.pages.find((entry) => entry.id === 'ClientDetail')
		const link = client.config.headerActions.find(
			(action) => action.id === 'open-organisation',
		)
		expect(link.target).toBe('/organisations/{objectId}')
		expect(link.visibleWhen).toEqual({
			field: 'type',
			op: 'eq',
			value: 'organization',
		})
	})
})
