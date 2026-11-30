/**
 * The async half of the Nextcloud Dashboard widgets (see mountDashboardWidget.js):
 * Vue, pinia, translations and the nextcloud-vue stylesheet, loaded only when
 * the Dashboard draws a pipelinq widget.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateFilePath } from '@nextcloud/router'
import { createApp } from 'vue'
import pinia from './pinia.js'

/**
 * Link nextcloud-vue's stylesheet (css/nextcloud-vue.css, copied there by the
 * build) once, before the first widget mounts.
 *
 * @param {string} version The `v` cache key of the entry script.
 * @return {void}
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function linkLibraryStylesheet(version = '') {
	if (document.querySelector('link[data-pipelinq-library-css]') || document.querySelector('link[href*="/pipelinq/css/nextcloud-vue.css"]')) {
		return
	}
	const link = document.createElement('link')
	link.rel = 'stylesheet'
	link.href = generateFilePath('pipelinq', 'css', 'nextcloud-vue.css') + (version ? '?v=' + encodeURIComponent(version) : '')
	link.dataset.pipelinqLibraryCss = ''
	document.head.appendChild(link)
}

/**
 * Mount one widget's SFC into the element the Dashboard gave it.
 *
 * `mount(el)` renders INSIDE `el` (Vue 3), which is right for a container the
 * Dashboard owns; props go as createApp's second argument, not `propsData`.
 *
 * @param {HTMLElement} el The widget's content element.
 * @param {object} Component The widget SFC.
 * @param {string} title The widget title.
 * @param {string} [version] The `v` cache key, for the stylesheet link.
 * @return {object} The mounted Vue app.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function mountWidget(el, Component, title, version = '') {
	linkLibraryStylesheet(version)
	const app = createApp(Component, { title })
	app.mixin({ methods: { t, n } })
	app.use(pinia)
	app.mount(el)
	return app
}
