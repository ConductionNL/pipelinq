// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An admin creates a skill: it is stored as an OpenRegister object of the
 * skill schema, which maps to schema:DefinedTerm, and is then offered for
 * assignment, because an agent profile holds skills by reference.
 *
 * @spec openspec/specs/skill-routing/spec.md#requirement-skill-definition-entity-enterprise
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const objectStore = vi.hoisted(() => ({
	saveObject: vi.fn(),
	fetchCollection: vi.fn(),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => objectStore,
}))

const { useSkillsStore } = await import('../../src/store/modules/skills.js')

const register = JSON.parse(
	readFileSync(resolve(__dirname, '../../lib/Settings/pipelinq_register.json'), 'utf8'),
)
const schemas = register.components.schemas

describe('Create a skill', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		objectStore.saveObject.mockReset()
		objectStore.fetchCollection.mockReset()
	})

	it('the skill schema is a schema:DefinedTerm with a required title and category list', () => {
		const skill = schemas.skill
		expect(skill['x-schema-org']).toBe('schema:DefinedTerm')
		expect(skill.required).toEqual(['title'])
		expect(skill.properties.title.type).toBe('string')
		expect(skill.properties.categories).toMatchObject({ type: 'array', items: { type: 'string' } })
	})

	it('saves the skill as an OpenRegister object of the skill schema and lists it as assignable', async () => {
		const data = { title: 'Vergunningen', categories: ['vergunningen', 'omgevingsrecht'] }
		const saved = { id: 'sk-1', ...data, isActive: true }
		objectStore.saveObject.mockResolvedValue(saved)
		objectStore.fetchCollection.mockResolvedValue([saved])

		const store = useSkillsStore()
		const result = await store.saveSkill(data)

		expect(objectStore.saveObject).toHaveBeenCalledWith('skill', data)
		expect(result).toEqual(saved)
		expect(objectStore.fetchCollection).toHaveBeenCalledWith('skill', { _limit: 100 })
		expect(store.activeSkills.map((s) => s.title)).toEqual(['Vergunningen'])
		expect(store.getSkillById('sk-1').categories).toEqual(['vergunningen', 'omgevingsrecht'])
	})

	it('an agent profile is assigned skills by their object reference', () => {
		expect(schemas.agentProfile.properties.skills).toMatchObject({
			type: 'array',
			items: { type: 'string', format: 'uuid' },
		})
	})
})
