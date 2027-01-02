/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * Turn a section that takes page-level values into a dashboard grid widget.
 *
 * A dashboard page writes its page filters (a period, a team) into the shared
 * workspace context the library provides on `cnWorkspaceContext`. A section
 * that used to receive that value as a prop from a hand-written host view
 * reads it from there instead, so it can be one tab of a declared `tabs`
 * widget and follow the page's own filter.
 *
 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
 */

import { h, isRef } from 'vue'

/**
 * Read the workspace bag whether it is provided as a ref or as a plain object.
 *
 * @param {object|null} injected The injected `cnWorkspaceContext`.
 * @return {object} The workspace values, never null.
 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
 */
export function workspaceValues(injected) {
	if (!injected) {
		return {}
	}
	const bag = isRef(injected) ? injected.value : injected
	return bag && typeof bag === 'object' ? bag : {}
}

/**
 * Build a grid widget around a section that takes page-level values.
 *
 * @param {object} options The widget to build.
 * @param {string} options.name The widget component name.
 * @param {object} options.section The section component to render.
 * @param {(ctx: {workspace: object, content: object}) => object} options.mapProps
 *   The section's props from the page's workspace and the widget's content.
 * @return {object} A Vue component.
 * @spec openspec/changes/declarative-pages-g3-2-search-queries/specs/marketing-campaign-attribution/spec.md
 */
export function workspaceTabWidget({ name, section, mapProps }) {
	return {
		name,
		inheritAttrs: false,
		inject: {
			cnWorkspaceContext: { default: null },
		},
		props: {
			content: { type: Object, default: () => ({}) },
		},
		render() {
			return h(
				section,
				mapProps({
					workspace: workspaceValues(this.cnWorkspaceContext),
					content: this.content || {},
				}),
			)
		},
	}
}
