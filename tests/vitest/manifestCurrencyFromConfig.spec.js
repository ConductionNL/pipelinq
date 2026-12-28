/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Every amount the manifest formats as money follows the reporting currency
 * the administrator chose in setup (the `currency` app config), never a
 * literal code: the loyalty reporting dashboard, the client page's lead
 * values and the POS shift, transaction, refund and till-audit pages
 * included (ConductionNL/pipelinq#5770). Table cells format money without
 * the app config, so seedPageAppConfig fills the token in for them.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-002-configured-currency-drives-reporting
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { describe, expect, it } from 'vitest'
import bundledManifest from '../../src/manifest.json'
import { seedPageAppConfig } from '../../src/utils/pageAppConfig.js'

const modules = import.meta.glob('../../src/manifest.d/*.json', {
	eager: true,
	import: 'default',
})
const fragments = Object.keys(modules)
	.sort()
	.map((name) => modules[name])

/**
 * Every object in a tree that names a currency, with the page it sits on.
 *
 * @param {*} node The tree.
 * @param {string} page The page id.
 * @param {object[]} found The entries found so far.
 * @return {object[]} `{ page, currency }` for each object with a `currency`.
 */
function currencies(node, page, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => currencies(child, page, found))
	} else if (node && typeof node === 'object') {
		if (typeof node.currency === 'string') {
			found.push({ page, currency: node.currency })
		}
		Object.values(node).forEach((child) => currencies(child, page, found))
	}
	return found
}

/**
 * The currencies named on every page of a manifest.
 *
 * @param {object} manifest The manifest.
 * @return {object[]} `{ page, currency }` entries.
 */
function pageCurrencies(manifest) {
	return (manifest.pages || []).flatMap((page) =>
		currencies([page.config, page.widgets], page.id),
	)
}

function merged () {
  return buildManifest(structuredClone(bundledManifest), fragments.map((f) => structuredClone(f)))
}

describe('money in the manifest follows the setup currency', () => {
	it('names no literal currency code on any page or fragment', () => {
		const sources = [bundledManifest, ...fragments]
		const literal = sources
			.flatMap(pageCurrencies)
			.filter((entry) => entry.currency !== '@config.currency')
		expect(literal).toEqual([])
	})

	it.each([
		'LoyaltyReporting',
		'ClientDetail',
		'PosRefundDetail',
		'PosTransactionDetail',
		'CashShiftDetail',
		'KassakoppelingAuditList',
	])('%s formats its amounts with @config.currency', (id) => {
		const page = merged().pages.find((candidate) => candidate.id === id)
		const found = currencies([page.config, page.widgets], id)
		expect(found.length).toBeGreaterThan(0)
		expect(found.every((entry) => entry.currency === '@config.currency')).toBe(true)
	})

	it('renders every page in the configured currency once seeded', () => {
		const manifest = seedPageAppConfig(merged(), { currency: 'usd' })
		const named = manifest.pages.flatMap((page) =>
			currencies({ ...page.config, appConfig: undefined }, page.id),
		)
		expect(named.length).toBeGreaterThan(0)
		expect(named.filter((entry) => entry.currency !== 'USD')).toEqual([])
	})
})
