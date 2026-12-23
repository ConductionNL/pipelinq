/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every component that renders a definition list (<dt>/<dd>) resets the
 * padding Nextcloud's server.css gives those elements.
 *
 * THE FAILURE THIS GUARDS: server.css pads every dt and dd 12px and gives dt
 * a 130px, end-aligned, non-wrapping width. A pipelinq facts list without its
 * own reset therefore renders tall rows with right-aligned labels, where the
 * boards draw compact rows with the label at the start (live pixel pass
 * live-pipelinq-5, 7 Dec 2026; first fixed for PqPersonal/PqSynchronisation).
 * The test reads each .vue file's style blocks.
 *
 * @spec openspec/specs/board-look/spec.md#REQ-BL-001
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')

/**
 * Every .vue file under a directory.
 *
 * @param {string} dir The directory.
 * @return {string[]} Absolute file paths.
 */
function vueFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return vueFiles(path)
		}
		return name.endsWith('.vue') ? [path] : []
	})
}

/**
 * Whether a component's styles reset the padding of its dt elements.
 *
 * @param {string} source The .vue source.
 * @return {boolean} True when a rule selecting dt sets padding to 0.
 */
function resetsDtPadding(source) {
	const css = [...source.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)]
		.map((m) => m[1])
		.join('\n')
	return [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].some(
		([, selector, body]) =>
			/\bdt\b/.test(selector) && /padding(-[a-z-]+)?\s*:\s*0\b/.test(body),
	)
}

describe('definition lists reset server.css dt/dd padding', () => {
	const withDl = vueFiles(resolve(root, 'src'))
		.filter((file) => /<dt[\s>]/.test(readFileSync(file, 'utf8')))
		.map((file) => relative(root, file))

	it('finds the facts lists', () => {
		expect(withDl.length).toBeGreaterThan(10)
	})

	it.each(withDl)('%s resets dt padding', (file) => {
		expect(resetsDtPadding(readFileSync(resolve(root, file), 'utf8'))).toBe(true)
	})

	it('flags a list without a reset', () => {
		expect(
			resetsDtPadding(
				'<template><dl><dt>a</dt></dl></template><style scoped>.x dt { color: red; }</style>',
			),
		).toBe(false)
	})
})
