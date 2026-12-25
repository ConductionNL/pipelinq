// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A default n() for every spec, the way Nextcloud gives the page a global n
 * beside t and main.js mixes both into every component.
 *
 * Specs stub t themselves and many never stubbed n, so a count that moved
 * from t() to n() failed only in the test harness. This picks the form by
 * the count, fills %n and {placeholders}, and is overridden by any spec that
 * sets its own globalThis.n or passes n in its mount mocks.
 */

import { config } from '@vue/test-utils'

/**
 * Pick the singular or plural form and fill it.
 *
 * @param {string} app The app id.
 * @param {string} one The singular form.
 * @param {string} other The plural form.
 * @param {number} count The count.
 * @param {object} vars The placeholders.
 * @return {string} The filled form.
 */
function translatePlural(app, one, other, count, vars = {}) {
	return String(count === 1 ? one : other)
		.replace('%n', String(count))
		.replace(/\{(\w+)\}/g, (whole, key) =>
			key in vars ? String(vars[key]) : whole,
		)
}

if (typeof globalThis.n !== 'function') {
	globalThis.n = translatePlural
}
config.global.mocks = { n: translatePlural, ...config.global.mocks }
