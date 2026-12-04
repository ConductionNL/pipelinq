/**
 * Shared Nextcloud-Dashboard widget bootstrap (Vue 3).
 *
 * Every `pipelinq-*Widget.js` entry point registers one widget with
 * `OCA.Dashboard.register()` and mounts a single SFC into the element the
 * dashboard hands the callback. Nextcloud runs every enabled widget's load()
 * on every Dashboard, shown or not, so this file and the entries import
 * nothing heavy: Vue, pinia, the widget's SFC (with nextcloud-vue) and the
 * library stylesheet load (dashboardWidgetApp.js) only when the Dashboard
 * draws the widget. The six entries were byte-identical apart from
 * the widget id and the component, so the shape lives here once.
 *
 * The entries are written and added as `pipelinq-<entry>-l10nOnDemand.js`:
 * Util::addScript adds the app's whole translation catalogue (0.9 MB in Dutch)
 * with any script whose file name does not hold "l10n". The catalogue loads
 * here instead, with the widget, before it mounts.
 *
 * Vue 3 notes that this file encodes, all of which are silent if got wrong:
 *
 *  - `Vue.extend(Component)` + `new View({ propsData })` is Vue 2. In Vue 3 the
 *    equivalent is `createApp(Component, props)` — props are passed as the
 *    second argument, NOT as `propsData`, which Vue 3 ignores entirely (the
 *    widget would render with its prop defaults and no error).
 *  - `Vue.mixin` / `Vue.use` are per-app-instance now; a global call would
 *    silently apply to nothing.
 *  - `PiniaVuePlugin` was Vue-2 only; pinia is a normal plugin.
 *  - `$mount(el)` REPLACED `el`; `mount(el)` renders INSIDE it. That is the
 *    correct behaviour for a dashboard widget, whose `el` is a container the
 *    dashboard owns and re-uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/**
 * The `v` cache key the entry script was served with, for the stylesheet link.
 * Read while the entry runs: `document.currentScript` is null afterwards.
 */
const version = (() => {
	try {
		return new URL(document.currentScript.src).searchParams.get('v') || ''
	} catch {
		return ''
	}
})()

// Where the entry was served from, and its CSP nonce, for the catalogue.
const ownScript = (typeof document !== 'undefined' && document.currentScript) || null

let translations = null

/**
 * The URL of pipelinq's catalogue in the page's language, next to the entry
 * script (`apps/pipelinq/l10n/<lang>.js`), or null when the page names none.
 *
 * @param {HTMLScriptElement|null} script The entry's script element.
 * @param {string} lang The page's language (`<html lang>`, `nl` or `de-DE`).
 * @return {string|null} The URL.
 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function catalogueUrl(script, lang) {
	if (!script || !script.src || !lang) {
		return null
	}
	try {
		const url = new URL(`../l10n/${lang.replace(/-/g, '_')}.js`, script.src)
		if (version) {
			url.searchParams.set('v', version)
		}
		return url.toString()
	} catch {
		return null
	}
}

/**
 * Load pipelinq's catalogue once, unless the page already holds it. A
 * catalogue that does not load leaves the widgets in English.
 *
 * @return {Promise<void>} Settles when the catalogue is in, or failed.
 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function loadTranslations() {
	if (translations === null) {
		translations = new Promise((resolve) => {
			const registry = window._oc_l10n_registry_translations
			const src = catalogueUrl(ownScript, document.documentElement.getAttribute('lang') || '')
			if ((registry && registry.pipelinq) || src === null) {
				resolve()
				return
			}
			const tag = document.createElement('script')
			tag.src = src
			if (ownScript && ownScript.nonce) {
				tag.nonce = ownScript.nonce
			}
			tag.onload = () => resolve()
			tag.onerror = () => resolve()
			document.head.appendChild(tag)
		})
	}
	return translations
}

/**
 * Register one Nextcloud dashboard widget backed by a Vue 3 SFC.
 *
 * @param {string} widgetId The dashboard widget id registered in PHP.
 * @param {(() => Promise<object>)|object} loadComponent `() => import('./views/widgets/X.vue')`, loaded when the widget is drawn; a component object is mounted as is.
 * @return {void}
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function registerDashboardWidget(widgetId, loadComponent) {
	OCA.Dashboard.register(widgetId, (el, { widget }) => {
		const component = typeof loadComponent === 'function'
			? Promise.resolve(loadComponent()).then((module) => (module && module.default) || module)
			: Promise.resolve(loadComponent)
		return Promise.all([import(/* webpackChunkName: "dashboard-widget-app" */ './dashboardWidgetApp.js'), component, loadTranslations()])
			.then(([app, Component]) => app.mountWidget(el, Component, widget.title, version))
			.catch((error) => {
				console.error('[pipelinq] dashboard widget failed to load', widgetId, error)
			})
	})
}
