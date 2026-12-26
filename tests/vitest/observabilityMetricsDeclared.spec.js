/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The metrics endpoint is declarative: src/manifest.json names what OpenRegister's
 * AppHost engine counts. These tests hold the declarations the prometheus-metrics
 * scenarios depend on (which schema, which grouping, which filter); the counting
 * itself is the engine's.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-crm-entity-count-metrics
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const metrics = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).observability.metrics
const metric = (name) => metrics.find((entry) => entry.name === name)
const checks = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).observability.health.checks
const check = (id) => checks.find((entry) => entry.id === id)

describe('the declared Pipelinq metrics', () => {
	it('counts clients and contacts by their own schema, as gauges', () => {
		for (const [name, schema] of [
			['clients_total', 'client'],
			['contacts_total', 'contact'],
		]) {
			expect(metric(name).type, name).toBe('gauge')
			expect(metric(name).source, name).toEqual({
				kind: 'objectCount',
				register: 'pipelinq',
				schema,
			})
		}
	})

	it('counts leads by status and pipeline', () => {
		expect(metric('leads_total').type).toBe('gauge')
		expect(metric('leads_total').source).toEqual({
			kind: 'objectCount',
			register: 'pipelinq',
			schema: 'lead',
			groupBy: ['status', 'pipeline'],
		})
	})

	it('counts service requests as tickets of type request, by status', () => {
		expect(metric('service_requests_total').type).toBe('gauge')
		expect(metric('service_requests_total').source).toEqual({
			kind: 'objectCount',
			register: 'pipelinq',
			schema: 'ticket',
			filter: { ticketType: 'request' },
			groupBy: ['status'],
		})
	})

	it('sums the lead value by pipeline over every status, with no status filter', () => {
		expect(metric('leads_value_total').type).toBe('gauge')
		expect(metric('leads_value_total').source).toEqual({
			kind: 'objectSum',
			register: 'pipelinq',
			schema: 'lead',
			field: 'value',
			groupBy: ['pipeline'],
		})
	})

	it('declares a database check that fails the probe and a filesystem check that only degrades it', () => {
		expect(checks.map((entry) => entry.id)).toEqual(['database', 'filesystem'])
		expect(check('database')).toEqual({ id: 'database', type: 'database' })
		expect(check('filesystem')).toEqual({
			id: 'filesystem',
			type: 'filesystem',
			severity: 'degraded',
		})
	})
})
