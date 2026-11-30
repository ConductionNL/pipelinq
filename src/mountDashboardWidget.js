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

/**
 * Register one Nextcloud dashboard widget backed by a Vue 3 SFC.
 *
 * @param {string} widgetId The dashboard widget id registered in PHP.
 * @param {(() => Promise<object>)|object} loadComponent `() => import('./views/widgets/X.vue')`, loaded when the widget is drawn; a component object is mounted as is.
 * @return {void}
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function registerDashboardWidget(widgetId, loadComponent) {
	OCA.Dashboard.register(widgetId, (el, { widget }) => {
		const component = typeof loadComponent === 'function'
			? Promise.resolve(loadComponent()).then((module) => (module && module.default) || module)
			: Promise.resolve(loadComponent)
		return Promise.all([import(/* webpackChunkName: "dashboard-widget-app" */ './dashboardWidgetApp.js'), component])
			.then(([app, Component]) => app.mountWidget(el, Component, widget.title, version))
			.catch((error) => {
				console.error('[pipelinq] dashboard widget failed to load', widgetId, error)
			})
	})
}
