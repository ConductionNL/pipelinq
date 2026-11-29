#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// backend-l10n-keys.js — the catalogue keys the server can translate.
//
// WHY THIS EXISTS
//
//   Nextcloud decodes an app's WHOLE l10n/<lang>.json whenever PHP translates
//   one of its strings: every page that renders a pipelinq dashboard widget title
//   decodes the whole nl.json (pipelinq 914 KB; dossiq's 1.36 MB costs ~6.5 ms
//   per render, perf-K2, 29 Nov 2026),
//   while PHP uses a few percent of those keys. The browser reads only
//   l10n/<lang>.js. The decision (FINISH-ORDER.md DECISIONS, 29 Nov 2026,
//   "fleet backend l10n catalogue size", option (a)) is to let the .json hold
//   only what PHP translates, with this scanner FIRST, so a key the server
//   translates is never dropped and rendered in English.
//
// WHAT COUNTS AS A BACKEND KEY
//
//   A catalogue key is a backend key when it appears as a string literal
//   anywhere in the server tree: lib/, templates/ and appinfo/, in PHP, JSON
//   and XML. That is a deliberate superset. It covers the literal
//   `$l->t('…')` calls, and also every key PHP translates through a variable,
//   because in pipelinq each such key is itself written somewhere in that tree:
//   a refusal sentence a service returns, a status-label constant, the
//   number words of the worklist, the literal phrases a helper is handed. A plural key
//   `_<singular>_::_<plural>_` counts when both forms appear.
//
//   What the superset cannot see is a key that reaches `t()` from OUTSIDE the
//   tree (another app's sentence, a stored row). So every call of `t()` or
//   `n()` whose first argument is not a string literal must be listed in
//   scripts/backend-l10n-dynamic-sites.json with where its keys come from. A new
//   unlisted site, or a listed one that is gone, fails `--check`, and a site
//   whose keys come from outside the tree must name those keys under `keys`.
//
// Usage:
//   node scripts/backend-l10n-keys.js           print the summary
//   node scripts/backend-l10n-keys.js --check   exit 1 on an undeclared site
//   node scripts/backend-l10n-keys.js --list    print the backend keys
//
// Exit codes:
//   0 — summary printed, or --check found every dynamic site declared
//   1 — --check found an undeclared, stale or keyless external site

'use strict'

const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')

/** The directories whose files the server reads. */
const SERVER_DIRS = ['lib', 'templates', 'appinfo']

/** The file types in those directories that can carry a translatable string. */
const SERVER_EXTENSIONS = ['.php', '.json', '.xml']

/** Where the dynamic call sites are declared. */
const SITES_FILE = path.join('scripts', 'backend-l10n-dynamic-sites.json')

/**
 * Every file under the server directories, relative to the root, sorted.
 *
 * @param {string} root The app root.
 * @return {string[]} The paths.
 */
function serverFiles(root) {
	const out = []
	const walk = (dir) => {
		if (!fs.existsSync(path.join(root, dir))) {
			return
		}
		for (const entry of fs.readdirSync(path.join(root, dir), { withFileTypes: true })) {
			const rel = path.join(dir, entry.name)
			if (entry.isDirectory()) {
				walk(rel)
			} else if (SERVER_EXTENSIONS.includes(path.extname(entry.name))) {
				out.push(rel)
			}
		}
	}
	SERVER_DIRS.forEach(walk)
	return out.sort()
}

/**
 * Unescape the body of a PHP single-quoted string: only \' and \\ mean anything.
 *
 * @param {string} body The text between the quotes.
 * @return {string} The string's value.
 */
function unescapeSingle(body) {
	return body.replace(/\\(['\\])/g, '$1')
}

/**
 * Unescape the body of a double-quoted string (PHP or JSON).
 *
 * @param {string} body The text between the quotes.
 * @return {string} The string's value, or the body as written when it is not valid JSON escaping.
 */
function unescapeDouble(body) {
	try {
		return JSON.parse(`"${body}"`)
	} catch {
		return body.replace(/\\(["\\$])/g, '$1')
	}
}

/**
 * Every string literal in a source text: single- and double-quoted strings,
 * and the text content of XML elements.
 *
 * @param {string} text The source.
 * @return {Set<string>} The literals.
 */
function literalsIn(text) {
	const found = new Set()
	for (const m of text.matchAll(/'((?:[^'\\]|\\.)*)'/gs)) {
		found.add(unescapeSingle(m[1]))
	}
	for (const m of text.matchAll(/"((?:[^"\\]|\\.)*)"/gs)) {
		found.add(unescapeDouble(m[1]))
	}
	for (const m of text.matchAll(/>([^<>]+)</g)) {
		found.add(m[1].trim())
	}
	return found
}

/**
 * The two forms of a plural key `_<singular>_::_<plural>_`, or null.
 *
 * @param {string} key The catalogue key.
 * @return {string[]|null} [singular, plural].
 */
function pluralForms(key) {
	const m = /^_(.*)_::_(.*)_$/s.exec(key)
	return m ? [m[1], m[2]] : null
}

/**
 * The catalogue keys the server tree writes as a literal.
 *
 * @param {string[]} keys The catalogue's keys.
 * @param {Set<string>} literals The server tree's literals.
 * @return {string[]} The backend keys, in catalogue order.
 */
function backendKeys(keys, literals) {
	return keys.filter((key) => {
		const forms = pluralForms(key)
		if (forms !== null) {
			return literals.has(forms[0]) && literals.has(forms[1])
		}
		return literals.has(key)
	})
}

/**
 * The first argument of a call, from its first character to the comma or
 * closing parenthesis at its own depth.
 *
 * @param {string} text  The source.
 * @param {number} start Where the argument starts.
 * @return {string} The argument, trimmed.
 */
function firstArgument(text, start) {
	let depth = 0
	let i = start
	for (; i < text.length; i++) {
		const c = text[i]
		if (c === '(' || c === '[') {
			depth++
		} else if (c === ')' || c === ']') {
			if (depth === 0) {
				break
			}
			depth--
		} else if (c === ',' && depth === 0) {
			break
		}
	}
	return text.slice(start, i).trim()
}

/**
 * Every call of t() or n() whose first argument is not a string literal.
 *
 * A named first argument (`text:`, `singular:`) is looked through. The site is
 * named `<file>::<method>` plus its expression, so it stays the same when
 * lines above it move.
 *
 * @param {string} rel  The file, relative to the root.
 * @param {string} text Its source.
 * @return {Array<{site: string, line: number}>} The sites.
 */
function dynamicSitesIn(rel, text) {
	const sites = []
	const call = /(?:->|::|\?->)\s*(?:t|n)\(\s*(?:(?:text|singular)\s*:\s*)?/g
	for (const m of text.matchAll(call)) {
		const start = m.index + m[0].length
		const first = text[start]
		if (first === "'" || first === '"' || first === ')') {
			continue
		}
		const expression = firstArgument(text, start)
		const before = text.slice(0, m.index)
		const fn = [...before.matchAll(/function\s+(\w+)\s*\(/g)].pop()
		sites.push({
			site: `${rel}::${fn ? fn[1] : '(file)'}::${expression}`,
			line: before.split('\n').length,
		})
	}
	return sites
}

/**
 * Read the declared dynamic sites.
 *
 * @param {string} root The app root.
 * @return {Object<string, {source: string, keys?: string[]}>} By site.
 */
function declaredSites(root) {
	const file = path.join(root, SITES_FILE)
	if (!fs.existsSync(file)) {
		return {}
	}
	return JSON.parse(fs.readFileSync(file, 'utf8')).sites || {}
}

/**
 * Compare the found dynamic sites with the declared ones.
 *
 * A declared site's `source` is `tree` when its keys are literals in the
 * server tree, or `external` when they come from outside it; an external site
 * must list its keys.
 *
 * @param {Array<{site: string, line: number}>} found The sites in the code.
 * @param {Object<string, {source: string, keys?: string[]}>} declared The declarations.
 * @return {string[]} One sentence per problem.
 */
function siteProblems(found, declared) {
	const problems = []
	const names = new Set(found.map((s) => s.site))
	for (const { site, line } of found) {
		if (!(site in declared)) {
			problems.push(`undeclared dynamic t()/n() site (line ${line}): ${site}`)
		}
	}
	for (const [site, entry] of Object.entries(declared)) {
		if (!names.has(site)) {
			problems.push(`declared site no longer in the code: ${site}`)
		} else if (entry.source !== 'tree' && entry.source !== 'external') {
			problems.push(`site source must be "tree" or "external": ${site}`)
		} else if (entry.source === 'external' && !(Array.isArray(entry.keys) && entry.keys.length > 0)) {
			problems.push(`external site lists no keys: ${site}`)
		}
	}
	return problems
}

/**
 * Scan the app.
 *
 * @param {string} root The app root.
 * @return {{keys: string[], total: number, sites: Array<{site: string, line: number}>, problems: string[]}} The result.
 */
function scan(root = REPO_ROOT) {
	const catalogue = JSON.parse(fs.readFileSync(path.join(root, 'l10n', 'en.json'), 'utf8')).translations || {}
	const literals = new Set()
	const sites = []
	for (const rel of serverFiles(root)) {
		const text = fs.readFileSync(path.join(root, rel), 'utf8')
		literalsIn(text).forEach((l) => literals.add(l))
		if (rel.endsWith('.php')) {
			sites.push(...dynamicSitesIn(rel, text))
		}
	}
	const declared = declaredSites(root)
	const external = Object.values(declared)
		.filter((entry) => entry.source === 'external')
		.flatMap((entry) => entry.keys || [])
	external.forEach((k) => literals.add(k))
	const keys = backendKeys(Object.keys(catalogue), literals)
	return { keys, total: Object.keys(catalogue).length, sites, problems: siteProblems(sites, declared) }
}

if (require.main === module) {
	const result = scan()
	if (process.argv.includes('--list')) {
		result.keys.forEach((k) => process.stdout.write(`${JSON.stringify(k)}\n`))
		process.exit(0)
	}
	process.stdout.write(`backend keys: ${result.keys.length} of ${result.total}; dynamic t()/n() sites: ${result.sites.length}\n`)
	result.problems.forEach((p) => process.stdout.write(`  ${p}\n`))
	if (process.argv.includes('--check') && result.problems.length > 0) {
		process.stdout.write(`Declare each site in ${SITES_FILE} (source "tree" or "external" with its keys).\n`)
		process.exit(1)
	}
}

module.exports = {
	backendKeys,
	dynamicSitesIn,
	literalsIn,
	pluralForms,
	scan,
	siteProblems,
}
