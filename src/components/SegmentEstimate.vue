<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. -->
<!--
  - The segment form's estimate, mounted under the rules field as its
  - `hintWidget` (src/manifest.d/75-marketing-blasts.json). The rules are
  - edited by nc-vue's condition-group field; this asks a debounced
  - POST /api/segments/preview to validate and size them.
  -
  - Unfinished conditions are caught before anything is sent, so a row the
  - user has only just added is not reported as an error. Once every
  - condition is filled in, the server's verdict decides: until it says the
  - rules are valid the form's Save is held (`invalid`), and a rejection lands
  - on the condition its path names (`node-errors`) or here.
  -->
<template>
	<div class="segment-estimate">
		<div class="segment-estimate__note" role="status" aria-live="polite">
			<template v-if="status === 'checking'">
				<NcLoadingIcon :size="16" />
				{{ t('pipelinq', 'Checking rules…') }}
			</template>
			<template v-else-if="status === 'valid'">
				<span class="segment-estimate__count">
					<AccountGroup :size="18" />
					{{ t('pipelinq', 'Estimated members:') }}
					<strong>{{ estimatedSize }}</strong>
				</span>
				<span>{{
					t(
						'pipelinq',
						'Updates as the data changes. A segment is a living rule, not a fixed list.',
					)
				}}</span>
			</template>
			<span v-else-if="status === 'incomplete'">
				{{ t('pipelinq', 'Complete every condition to see the estimate.') }}
			</span>
			<span v-else>
				{{
					t(
						'pipelinq',
						'No conditions yet. Add a condition to decide who belongs to this segment.',
					)
				}}
			</span>
		</div>

		<NcNoteCard
			v-if="generalError && Object.keys(nodeErrors).length === 0"
			type="error"
			class="segment-estimate__error">
			{{ generalError }}
		</NcNoteCard>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import { cloneTree, tally } from '../services/segmentRules.js'

const PREVIEW_DEBOUNCE_MS = 400

// The validator prefixes its message with the failing node's path, e.g.
// `$.children[1].children[0]: field "x" is not declared on the entity schema.`
const ERROR_PATH = /^(\$(?:\.children\[\d+\])*):\s*(.*)$/s

export default {
	name: 'SegmentEstimate',
	components: {
		AccountGroup,
		NcLoadingIcon,
		NcNoteCard,
	},

	props: {
		/** The rules tree (the field's value). */
		value: {
			type: [Object, Array],
			default: null,
		},

		/** Every answer of the form; `entityType` is the audience. */
		formData: {
			type: Object,
			default: () => ({}),
		},
	},

	emits: ['invalid', 'nodeErrors'],

	data() {
		return {
			// empty | incomplete | checking | valid | invalid | failed
			status: 'empty',
			estimatedSize: null,
			generalError: '',
			nodeErrors: {},
			previewTimer: null,
			// Only the newest request may set the result; an older one can
			// come back later.
			requestSeq: 0,
		}
	},

	computed: {
		tree() {
			return cloneTree(this.value)
		},

		entityType() {
			return this.formData?.entityType || 'contact'
		},

		/**
		 * What the preview depends on, as one string, so an equal tree does not ask again.
		 *
		 * @return {string}
		 */
		previewKey() {
			return JSON.stringify([this.entityType, this.tree])
		},
	},

	watch: {
		previewKey() {
			this.evaluate()
		},

		/**
		 * Tell the form whether Save may go: only a tree the server called valid
		 * (or one the form itself already holds as empty or unfinished).
		 *
		 * @param {string} next The new status.
		 *
		 * @spec openspec/specs/marketing-ui/spec.md#scenario-visual-rule-tree-with-live-validation
		 */
		status: {
			immediate: true,
			handler(next) {
				const holds = {
					checking: this.t('pipelinq', 'Checking rules…'),
					invalid:
						this.generalError || this.t('pipelinq', 'Invalid rules.'),

					failed: this.t('pipelinq', 'Could not validate rules.'),
				}
				this.$emit('invalid', holds[next] ?? null)
			},
		},
	},

	/**
	 * Check the initial tree.
	 *
	 * @spec openspec/specs/marketing-ui/spec.md#scenario-the-preview-counts-the-whole-tree
	 */
	mounted() {
		this.evaluate()
	},

	beforeUnmount() {
		clearTimeout(this.previewTimer)
	},

	methods: {
		/**
		 * Settle what can be told locally, and schedule a preview only for a
		 * tree whose every condition is filled in.
		 *
		 * @spec openspec/specs/marketing-ui/spec.md#scenario-the-preview-counts-the-whole-tree
		 */
		evaluate() {
			clearTimeout(this.previewTimer)
			this.requestSeq++
			this.generalError = ''
			this.estimatedSize = null
			this.setNodeErrors({})

			const { leaves, unfinished } = tally(this.tree)
			if (leaves === 0 && this.tree.children?.length === 0) {
				this.status = 'empty'
				return
			}
			if (unfinished > 0) {
				this.status = 'incomplete'
				return
			}
			this.status = 'checking'
			this.previewTimer = setTimeout(
				() => this.runPreview(),
				PREVIEW_DEBOUNCE_MS,
			)
		},

		/**
		 * Validate and size the unsaved tree in one request.
		 *
		 * @spec openspec/specs/marketing-ui/spec.md#scenario-the-preview-counts-the-whole-tree
		 */
		async runPreview() {
			const seq = this.requestSeq
			const data = await this.requestPreview()
			if (seq !== this.requestSeq) {
				return
			}
			this.showPreview(data)
		},

		/**
		 * Ask the server to validate the rules and estimate the segment.
		 *
		 * @return {Promise<object|null>} The answer, or null when it failed.
		 */
		async requestPreview() {
			try {
				const response = await axios.post(
					generateUrl('/apps/pipelinq/api/segments/preview'),
					{
						entityType: this.entityType,
						rules: this.tree,
					},
				)
				return response.data
			} catch {
				return null
			}
		},

		/**
		 * Show the preview: could not validate, the validator's message, or
		 * the estimated size.
		 *
		 * @param {object|null} data The answer.
		 */
		showPreview(data) {
			if (!data) {
				this.status = 'failed'
				this.generalError = this.t('pipelinq', 'Could not validate rules.')
				return
			}
			if (data.valid === false) {
				this.placeError(data.error || this.t('pipelinq', 'Invalid rules.'))
				this.status = 'invalid'
				return
			}
			this.estimatedSize = data.estimatedSize ?? 0
			this.status = 'valid'
		},

		/**
		 * Show the validator's message on the node its path names, or here when
		 * the path is missing or is the root.
		 *
		 * @param {string} message The validator's error.
		 *
		 * @spec openspec/specs/marketing-ui/spec.md#scenario-visual-rule-tree-with-live-validation
		 */
		placeError(message) {
			const match = ERROR_PATH.exec(message)
			if (match && match[1] !== '$') {
				this.generalError = match[2]
				this.setNodeErrors({ [match[1]]: match[2] })
				return
			}
			this.generalError = match ? match[2] : message
		},

		/**
		 * @param {object} errors Messages by node path, passed to the form's condition group.
		 */
		setNodeErrors(errors) {
			if (JSON.stringify(errors) !== JSON.stringify(this.nodeErrors)) {
				this.nodeErrors = errors
				this.$emit('nodeErrors', errors)
			}
		},
	},
}
</script>

<style scoped>
.segment-estimate {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin-top: 12px;
}

.segment-estimate__note {
	display: flex;
	flex-direction: column;
	gap: 4px;
	padding: 12px 14px;
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light, var(--color-background-hover));
	color: var(--color-primary-element-light-text, var(--color-main-text));
}

.segment-estimate__count {
	display: inline-flex;
	align-items: center;
	gap: 12px;
	font-size: 14px;
	font-weight: 700;
	line-height: 1.5;
}

.segment-estimate__error {
	margin: 0;
}
</style>
