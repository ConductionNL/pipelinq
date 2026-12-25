/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * pipelinq's register holds no case type: no schema for one in the base
 * register or any fragment, and the acceptance target is a plain string that
 * points at nothing.
 *
 * @spec openspec/specs/party-kind-registry/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const SETTINGS = path.resolve(__dirname, '../../lib/Settings')
const read = (file) => JSON.parse(fs.readFileSync(file, 'utf8'))
const registers = [
	read(path.join(SETTINGS, 'pipelinq_register.json')),
	...fs
		.readdirSync(path.join(SETTINGS, 'register.d'))
		.filter((name) => name.endsWith('.json'))
		.map((name) => read(path.join(SETTINGS, 'register.d', name))),
]
const schemas = Object.assign(
	{},
	...registers.map((register) => register.components?.schemas ?? {}),
)

describe('the party kind register', () => {
	it('holds no case type or record type schema', () => {
		const caseLike = Object.keys(schemas).filter((slug) =>
			/^(case|zaak|record)_?type|^(casetype|zaaktype|recordtype)$/i.test(slug),
		)
		expect(caseLike).toEqual([])
		expect(schemas.partyKindAcceptance).toBeDefined()
	})

	it('keeps the acceptance target an opaque string', () => {
		const target = schemas.partyKindAcceptance.properties.recordType
		expect(target.type).toBe('string')
		expect(target.$ref).toBeUndefined()
		expect(target.format).toBeUndefined()
		expect(target.enum).toBeUndefined()
		expect(schemas.partyLink.properties.recordType.type).toBe('string')
	})
})
