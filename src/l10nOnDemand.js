/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * pipelinq's translations, loaded when a script on another app's page needs
 * them. Util::addScript adds the app's whole catalogue (0.9 MB in Dutch)
 * with every script whose file name does not hold "l10n"; the Mail-page entry
 * is added under such a name and loads the catalogue here, when a dialog
 * opens.
 *
 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
 */

/**
 * The URL of the app's catalogue in the page's language, next to the given
 * script (`apps/<app>/l10n/<lang>.js`, with the script's `?v=` cache key), or
 * null when the page names no language.
 *
 * @param {HTMLScriptElement|{src: string}|null} script The script the catalogue sits next to.
 * @param {string} lang The page's language (`<html lang>`, `nl` or `de-DE`).
 * @return {string|null} The URL.
 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
 */
export function catalogueUrl(script, lang) {
	if (!script || !script.src || !lang) {
		return null
	}
	try {
		const own = new URL(script.src)
		const url = new URL(`../l10n/${lang.replace(/-/g, '_')}.js`, own)
		const version = own.searchParams.get('v')
		if (version) {
			url.searchParams.set('v', version)
		}
		return url.toString()
	} catch {
		return null
	}
}

/**
 * A loader of the app's catalogue for the given script: called, it loads the
 * catalogue once (unless the page already holds it) and settles when it is
 * in or failed; a catalogue that does not load leaves the texts in English.
 *
 * @param {string} appId The app.
 * @param {HTMLScriptElement|null} script The calling script (read `document.currentScript` while it runs).
 * @return {() => Promise<void>} The loader.
 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
 */
export function onDemandCatalogue(appId, script) {
	let loading = null
	return () => {
		if (loading === null) {
			loading = new Promise((resolve) => {
				const registry =
					typeof window !== 'undefined'
						? window._oc_l10n_registry_translations
						: null
				const lang =
					typeof document !== 'undefined'
						? document.documentElement.getAttribute('lang') || ''
						: ''
				const src = catalogueUrl(script, lang)
				if ((registry && registry[appId]) || src === null) {
					resolve()
					return
				}
				const tag = document.createElement('script')
				tag.src = src
				if (script && script.nonce) {
					tag.nonce = script.nonce
				}
				tag.onload = () => resolve()
				tag.onerror = () => resolve()
				document.head.appendChild(tag)
			})
		}
		return loading
	}
}
