/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manifest page's widgets as the specs read them. A converged page places
 * each widget as one top-level `widgets[]` entry (`widgetKey`, grid cell and
 * `props`); a page not converted yet still carries `config.widgets` and
 * `config.layout`. The conversion lands page group by page group, so the specs
 * read both and see one shape: the widget with `type`, its props at the top
 * level, and its cell with `widgetId`.
 */

const CELL_KEYS = ['gridX', 'gridY', 'gridWidth', 'gridHeight']

/**
 * Every widget of a page, with `id`, `type` and its props at the top level.
 *
 * @param {object} page The manifest page.
 * @return {Array<object>} The widgets, in page order.
 */
export function pageWidgets(page) {
	if (Array.isArray(page.widgets) && page.widgets.some((entry) => entry.widgetKey)) {
		return page.widgets.map((entry) => ({
			id: entry.id,
			type: entry.widgetKey,
			...(entry.props ?? {}),
		}))
	}
	return page.config?.widgets ?? []
}

/**
 * One widget of a page by id.
 *
 * @param {object} page The manifest page.
 * @param {string} id The widget id.
 * @return {object|undefined} The widget.
 */
export function pageWidget(page, id) {
	return pageWidgets(page).find((widget) => widget.id === id)
}

/**
 * Every grid cell of a page, as `{ widgetId, gridX, gridY, gridWidth, gridHeight, ... }`.
 *
 * A converged entry's own placement keys (such as `sizeToContent`) and its
 * `props.showTitle` come along, as a layout entry carried them.
 *
 * @param {object} page The manifest page.
 * @return {Array<object>} The cells.
 */
export function pageLayout(page) {
	if (Array.isArray(page.widgets) && page.widgets.some((entry) => entry.widgetKey)) {
		return page.widgets.map((entry) => {
			const { id, widgetKey: _key, slot: _slot, props, ...placement } = entry
			const cell = { widgetId: id, ...placement }
			for (const key of CELL_KEYS) {
				cell[key] = entry[key]
			}
			if (props && typeof props.showTitle === 'boolean') {
				cell.showTitle = props.showTitle
			}
			return cell
		})
	}
	return page.config?.layout ?? []
}
