<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<RecordTemplateSection
		class="task-templates"
		:name="t('pipelinq', 'Task templates')"
		:description="
			t(
				'pipelinq',
				'Fill in the task form in advance for callback requests. Agents choose a template on the task and may change every field.',
			)
		"
		:emptyText="t('pipelinq', 'No task templates yet.')"
		:source="source"
		:fields="fields"
		:cells="cells"
		:deleteQuestion="deleteQuestion"
		:translateProblem="problemText"
		testidPrefix="task-template"
		@loaded="loadUses" />
</template>

<script>
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import RecordTemplateSection from '../../components/admin/RecordTemplateSection.vue'
import {
	fillsOf,
	TASK_PRIORITIES,
	TASK_TEMPLATE_FIELDS,
	TASK_TEMPLATE_SOURCE,
	TASK_TYPES,
	termDays,
	usesKey,
	usesOf,
	usesRequest,
} from '../../services/taskTemplateAdmin.js'

/**
 * The task templates an admin keeps (board PqAdmin, Taaksjablonen). Each is an
 * OpenRegister record template of pipelinq's crmTask, saved public; the Tasks
 * page's create dialog offers them.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */
export default {
	name: 'TaskTemplateSettings',
	components: { RecordTemplateSection },

	data() {
		// uses: tasks started from each template in the last 30 days, by template id.
		return { source: TASK_TEMPLATE_SOURCE, groups: [], uses: {} }
	},

	computed: {
		/**
		 * @return {Array<object>} The board's Vult in column.
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		cells() {
			return [
				{
					id: 'fills',
					label: t('pipelinq', 'Fills in'),
					text: this.fillsText,
				},
				{
					id: 'used',
					label: t('pipelinq', 'Used, 30 days'),
					text: this.usedText,
				},
			]
		},

		/**
		 * The fields a task template fills, with their words and choices.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		fields() {
			const labels = {
				type: {
					label: t('pipelinq', 'Type'),
					options: TASK_TYPES.map((id) => ({
						id,
						label: this.typeLabel(id),
					})),
				},

				priority: {
					label: t('pipelinq', 'Priority'),
					options: TASK_PRIORITIES.map((id) => ({
						id,
						label: this.priorityLabel(id),
					})),
				},

				assigneeGroupId: {
					label: t('pipelinq', 'Group'),
					testid: 'group',
					options: this.groups.map((group) => ({
						id: group.id,
						label: group.displayname || group.id,
					})),
				},

				deadline: {
					label: t('pipelinq', 'Term in working days'),
					testid: 'term',
				},

				subject: { label: t('pipelinq', 'Subject') },
				description: { label: t('pipelinq', 'Description') },
			}
			return TASK_TEMPLATE_FIELDS.map((field) => ({
				...field,
				...labels[field.key],
			}))
		},
	},

	/**
	 * Read the Nextcloud groups for the group select when the section opens.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
	 */
	mounted() {
		this.loadGroups()
	},

	methods: {
		/**
		 * Read the Nextcloud groups. A failed read leaves a group as its id.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		async loadGroups() {
			try {
				const { data } = await axios.get(
					generateOcsUrl('cloud/groups/details'),
				)
				const groups = data?.ocs?.data?.groups
				this.groups = Array.isArray(groups) ? groups : []
			} catch {
				this.groups = []
			}
		},

		/**
		 * Count, per template, the tasks started from it in the last 30 days.
		 * A failed count leaves the cell empty.
		 *
		 * @param {Array<object>} templates The templates the section read.
		 * @return {Promise<void>}
		 * @spec openspec/specs/callback-management/spec.md#requirement-the-task-templates-say-how-often-they-were-used-req-tta-004
		 */
		async loadUses(templates) {
			const now = new Date()
			const counts = await Promise.all(
				templates.map(async (template) => {
					const id = usesKey(template)
					const { url, params } = usesRequest(id, now)
					try {
						const { data } = await axios.get(url, { params })
						return [id, usesOf(data)]
					} catch {
						return [id, null]
					}
				}),
			)
			this.uses = Object.fromEntries(counts)
		},

		/**
		 * How often a template was used in the last 30 days, in words (board
		 * column Gebruikt, 30 dagen); a template nobody used asks whether it is
		 * still needed.
		 *
		 * @param {object} template A stored template.
		 * @return {string}
		 * @spec openspec/specs/callback-management/spec.md#requirement-the-task-templates-say-how-often-they-were-used-req-tta-004
		 */
		usedText(template) {
			const count = this.uses[usesKey(template)]
			if (count === undefined || count === null) {
				return ''
			}
			if (count === 0) {
				return t('pipelinq', '0 times, still needed?')
			}
			return n('pipelinq', '%n time', '%n times', count)
		},

		/**
		 * @param {string} type A task type.
		 * @return {string} Its label in the reader's language.
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		typeLabel(type) {
			const labels = {
				callbackRequest: t('pipelinq', 'Callback request'),
				followUpTask: t('pipelinq', 'Follow-up task'),
				informationRequest: t('pipelinq', 'Information request'),
			}
			return labels[type] ?? type
		},

		/**
		 * @param {string} priority A priority.
		 * @return {string} Its label in the reader's language.
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		priorityLabel(priority) {
			const labels = {
				low: t('pipelinq', 'Low'),
				normal: t('pipelinq', 'Normal'),
				high: t('pipelinq', 'High'),
			}
			return labels[priority] ?? priority
		},

		/**
		 * What a template fills in, in words (board column Vult in).
		 *
		 * @param {object} template A stored template.
		 * @return {string}
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		fillsText(template) {
			const words = fillsOf(template).map(({ field, value }) => {
				if (field === 'type') {
					return this.typeLabel(value)
				}
				if (field === 'priority') {
					return t('pipelinq', 'priority {priority}', {
						priority: this.priorityLabel(value),
					})
				}
				if (field === 'deadline') {
					const days = Number(termDays(value))
					return n(
						'pipelinq',
						'term %n working day',
						'term %n working days',
						days,
					)
				}
				if (field === 'assigneeGroupId') {
					const group = this.groups.find(
						(candidate) => candidate.id === value,
					)
					return group?.displayname || value
				}
				return t('pipelinq', 'subject "{subject}"', { subject: value })
			})
			return words.length > 0
				? words.join(' · ')
				: t('pipelinq', 'Only the description')
		},

		/**
		 * @param {string} name A template's name.
		 * @return {string} The delete question.
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		deleteQuestion(name) {
			return t(
				'pipelinq',
				'Delete template "{name}"? Agents are no longer offered it when they create a task.',
				{ name },
			)
		},

		/**
		 * @param {string} problem A task template problem as the checks name it.
		 * @return {string} The problem in the reader's language.
		 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
		 */
		problemText(problem) {
			const texts = {
				'The subject has at most 255 characters.': t(
					'pipelinq',
					'The subject has at most 255 characters.',
				),

				'Choose a task type from the list.': t(
					'pipelinq',
					'Choose a task type from the list.',
				),

				'Choose a priority from the list.': t(
					'pipelinq',
					'Choose a priority from the list.',
				),

				'The term is a whole number of working days from 1 to 365.': t(
					'pipelinq',
					'The term is a whole number of working days from 1 to 365.',
				),
			}
			return texts[problem] ?? problem
		},
	},
}
</script>
