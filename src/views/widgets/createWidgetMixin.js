/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * What the dashboard's quick-create widgets (create lead, start request)
 * share: the manifest's `title` prop, the object-type registry they post to,
 * the picked client, and the submit and success state.
 *
 * The host keeps its own form, options and submit.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-23
 */

import { generateUrl } from '@nextcloud/router'
import { createWidgetObject } from './widgetObjects.js'

export default {
	props: {
		/**
		 * Widget heading, supplied by the manifest.
		 *
		 * Declared but not rendered here: the widget chrome draws the heading.
		 * Declaring it is what stops Vue's attribute fallthrough painting
		 * `title="…"` onto the component's root element, which would hover a
		 * browser tooltip over the whole widget.
		 */
		title: {
			type: String,
			required: true,
		},
	},

	data() {
		return {
			config: null,
			selectedClient: null,
			submitted: false,
			submitting: false,
			success: false,
			successLink: '',
		}
	},

	methods: {
		/**
		 * @param {object} client The client the user picked.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-23
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-widgets-ui/tasks.md#task-54
		 */
		onClientSelected(client) {
			this.selectedClient = client
		},

		/**
		 * Post the new object to its configured schema and show the success card
		 * with a link to it; a failure is logged and the form stays.
		 *
		 * @param {{schema: string, name: string, widget: string, path: string, body: () => object, failure: string}} created
		 *   The key of the schema in the registry, its name for the log, the widget name for the log,
		 *   the app path the link ends with the new id, the function that builds the body to post and the failure message.
		 * @return {Promise<void>}
		 */
		async submitCreated(created) {
			if (!this.config?.[created.schema]) {
				console.error(created.name + ' schema not configured')
				return
			}

			this.submitting = true
			try {
				const id = await createWidgetObject(this.config[created.schema], {
					body: created.body(),
					failure: created.failure,
				})
				this.successLink = generateUrl(created.path + id)
				this.success = true
			} catch (err) {
				console.error(created.widget + ' create error:', err)
			} finally {
				this.submitting = false
			}
		},

		/**
		 * Clear the client, the submit state and the success card.
		 *
		 * @return {void}
		 */
		clearSubmitState() {
			this.selectedClient = null
			this.submitted = false
			this.success = false
			this.successLink = ''
		},
	},
}
