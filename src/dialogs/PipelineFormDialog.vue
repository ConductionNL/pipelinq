<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -
  - PipelineFormDialog is the create/edit form for a pipeline, including its
  - property mappings and its ordered stages.
  -
  - The whole component IS the dialog, so it lives here rather than under
  - src/views/settings/ — a modal must never be written inline inside its
  - parent (ADR-004), and PipelineManager.vue and the pipeline board open it.
  -->
<template>
	<CnDialog
		width="wizard"
		size="large"
		:name="
			isEdit ? t('pipelinq', 'Edit pipeline') : t('pipelinq', 'New pipeline')
		"
		@closing="$emit('cancel')">
		<div class="pipeline-form">
			<!-- Pipeline properties -->
			<div class="form-section">
				<div class="form-group">
					<NcTextField
						:modelValue="form.title"
						:label="t('pipelinq', 'Title')"
						:error="!!errors.title"
						:helperText="errors.title"
						@update:modelValue="(v) => (form.title = v)" />
				</div>

				<div class="form-group">
					<NcTextField
						:modelValue="form.description"
						:label="t('pipelinq', 'Description')"
						@update:modelValue="(v) => (form.description = v)" />
				</div>

				<div class="form-row">
					<div class="form-group">
						<label>{{ t('pipelinq', 'View') }}</label>
						<NcSelect
							v-model="form.viewId"
							:options="viewOptions"
							:aria-label-combobox="t('pipelinq', 'View')"
							labelOutside
							:clearable="true"
							label="label"
							:reduce="(o) => o.value"
							:loading="loadingViews"
							:placeholder="t('pipelinq', 'Select a view')" />
						<span class="help-text">{{
							t(
								'pipelinq',
								'Select a saved view to define which schemas are shown in this pipeline.',
							)
						}}</span>
					</div>

					<div class="form-group">
						<NcCheckboxRadioSwitch
							v-model="form.isDefault"
							type="switch">
							{{ t('pipelinq', 'Default pipeline') }}
						</NcCheckboxRadioSwitch>
					</div>
				</div>

				<div class="form-group">
					<NcTextField
						:modelValue="form.totalsLabel"
						:label="t('pipelinq', 'Totals label')"
						:placeholder="t('pipelinq', 'e.g. EUR, hours, items')"
						@update:modelValue="(v) => (form.totalsLabel = v)" />
					<span class="help-text">{{
						t(
							'pipelinq',
							'Label shown next to column totals. Leave empty to hide totals.',
						)
					}}</span>
				</div>
			</div>

			<!-- Property Mappings -->
			<div class="form-section">
				<div class="mappings-header">
					<h4>{{ t('pipelinq', 'Property mappings') }}</h4>
					<NcButton variant="secondary" @click="addMapping">
						<template #icon>
							<Plus :size="20" />
						</template>
						{{ t('pipelinq', 'Add mapping') }}
					</NcButton>
				</div>

				<span class="help-text mapping-help">
					{{
						t(
							'pipelinq',
							'Configure which property determines the column placement for each schema, and optionally which property to sum in column totals.',
						)
					}}
				</span>

				<div
					v-if="form.propertyMappings.length === 0"
					class="mappings-empty">
					{{
						t(
							'pipelinq',
							'No mappings yet. Add at least one to map schema properties to pipeline columns.',
						)
					}}
				</div>

				<div v-else class="mappings-list">
					<div
						v-for="(mapping, index) in form.propertyMappings"
						:key="index"
						class="mapping-row">
						<div class="mapping-fields">
							<div class="mapping-field">
								<NcTextField
									:modelValue="mapping.schemaSlug"
									:label="t('pipelinq', 'Schema slug')"
									:placeholder="
										t('pipelinq', 'e.g. lead, request')
									"
									@update:modelValue="
										(v) => (mapping.schemaSlug = v)
									" />
							</div>
							<div class="mapping-field">
								<NcTextField
									:modelValue="mapping.columnProperty"
									:label="t('pipelinq', 'Column property')"
									:placeholder="
										t('pipelinq', 'e.g. stage, status')
									"
									@update:modelValue="
										(v) => (mapping.columnProperty = v)
									" />
							</div>
							<div class="mapping-field">
								<NcTextField
									:modelValue="mapping.totalsProperty || ''"
									:label="t('pipelinq', 'Totals property')"
									:placeholder="
										t('pipelinq', 'e.g. value (optional)')
									"
									@update:modelValue="
										(v) => (mapping.totalsProperty = v || null)
									" />
							</div>
						</div>
						<NcButton
							variant="tertiary"
							class="mapping-delete"
							:aria-label="
								t('pipelinq', 'Remove this property mapping')
							"
							@click="removeMapping(index)">
							<template #icon>
								<Delete :size="20" />
							</template>
						</NcButton>
					</div>
				</div>
			</div>

			<!-- Stages -->
			<div class="form-section">
				<div class="stages-header">
					<h4>{{ t('pipelinq', 'Stages') }}</h4>
					<NcButton variant="secondary" @click="addStage">
						<template #icon>
							<Plus :size="20" />
						</template>
						{{ t('pipelinq', 'Add stage') }}
					</NcButton>
				</div>

				<span v-if="errors.stages" class="error-text">{{
					errors.stages
				}}</span>

				<!-- Removing a stage that holds items asks first (pipeline 19). -->
				<div
					v-if="pendingRemoval"
					class="stage-removal"
					role="alert"
					data-testid="pipeline-stage-removal-warning">
					<p>{{ removalWarning }}</p>
					<div class="stage-removal__actions">
						<NcButton
							data-testid="pipeline-stage-removal-keep"
							@click="pendingRemoval = null">
							{{ t('pipelinq', 'Keep stage') }}
						</NcButton>
						<NcButton
							variant="error"
							data-testid="pipeline-stage-removal-confirm"
							@click="confirmRemoval">
							{{ t('pipelinq', 'Remove stage') }}
						</NcButton>
					</div>
				</div>
				<span v-if="moveError" class="error-text" role="alert">{{
					moveError
				}}</span>

				<div v-if="form.stages.length === 0" class="stages-empty">
					{{ t('pipelinq', 'No stages yet. Add at least one stage.') }}
				</div>

				<!--
					vuedraggable v4 (Vue 3) REQUIRES an `#item` slot: `computeNodes()`
					throws `draggable element must have an item slot` when only a
					default slot is present, which would blank this whole dialog. The
					v2 default-slot + inner `v-for` form is gone.

					The item slot iterates the BOUND list, so `form.stages` is now
					kept in display order (recomputeOrders sorts it in place) instead
					of being re-sorted into a separate `sortedStages` copy at render
					time. That also removes a latent index mismatch: `stageErrors` was
					always indexed by `form.stages` position while the template indexed
					it by `sortedStages` position, so validation messages attached to
					the wrong row whenever the two orders differed.
				-->
				<Draggable
					v-else
					v-model="form.stages"
					itemKey="order"
					class="stages-list"
					handle=".drag-handle"
					@end="recomputeOrders">
					<template #item="{ element: stage, index }">
						<div class="stage-row">
							<div class="stage-order">
								<span
									class="drag-handle"
									:title="t('pipelinq', 'Drag to reorder')"
									>&#x2630;</span
								>
								<div class="stage-reorder-buttons">
									<NcButton
										variant="tertiary"
										:disabled="index === 0"
										:aria-label="
											t('pipelinq', 'Move stage {name} up', {
												name: stage.name,
											})
										"
										@click="moveStage(stage, -1)">
										<template #icon>
											<ChevronUp :size="16" />
										</template>
									</NcButton>
									<NcButton
										variant="tertiary"
										:disabled="index === form.stages.length - 1"
										:aria-label="
											t('pipelinq', 'Move stage {name} down', {
												name: stage.name,
											})
										"
										@click="moveStage(stage, 1)">
										<template #icon>
											<ChevronDown :size="16" />
										</template>
									</NcButton>
								</div>
								<span class="order-number">{{ stage.order }}</span>
							</div>

							<div class="stage-fields">
								<NcTextField
									:modelValue="stage.name"
									:label="t('pipelinq', 'Stage name')"
									:error="!!stageErrors[index]?.name"
									:helperText="stageErrors[index]?.name"
									class="stage-name-field"
									@update:modelValue="(v) => (stage.name = v)" />

								<NcTextField
									:modelValue="String(stage.probability ?? '')"
									:label="t('pipelinq', 'Probability %')"
									type="number"
									:error="!!stageErrors[index]?.probability"
									:helperText="
										stageErrors[index]?.probability || ''
									"
									class="stage-probability-field"
									@update:modelValue="
										(v) =>
											(stage.probability =
												v === '' ? null : Number(v))
									" />

								<NcTextField
									v-if="!stage.isClosed"
									:modelValue="String(stage.maxItems ?? '')"
									:label="t('pipelinq', 'Limit')"
									type="number"
									min="1"
									:error="!!stageErrors[index]?.maxItems"
									:helperText="
										stageErrors[index]?.maxItems
										|| t('pipelinq', 'Empty means no limit')
									"
									class="stage-limit-field"
									data-testid="stage-limit"
									@update:modelValue="
										(v) =>
											(stage.maxItems =
												v === '' ? null : Number(v))
									" />

								<div class="stage-color-field">
									<label :for="'stage-color-' + index">{{
										t('pipelinq', 'Color')
									}}</label>
									<input
										:id="'stage-color-' + index"
										type="color"
										:value="stage.color || '#6b7280'"
										@input="
											(e) => (stage.color = e.target.value)
										" />
								</div>
							</div>

							<div class="stage-flags">
								<NcCheckboxRadioSwitch
									v-model="stage.isClosed"
									type="switch">
									{{ t('pipelinq', 'Closed') }}
								</NcCheckboxRadioSwitch>
								<NcCheckboxRadioSwitch
									v-model="stage.isWon"
									:disabled="!stage.isClosed"
									type="switch">
									{{ t('pipelinq', 'Won') }}
								</NcCheckboxRadioSwitch>
								<span
									v-if="stageErrors[index]?.isWon"
									class="error-text"
									>{{ stageErrors[index].isWon }}</span
								>
							</div>

							<NcButton
								variant="tertiary"
								class="stage-delete"
								:aria-label="
									t('pipelinq', 'Remove stage {name}', {
										name: stage.name,
									})
								"
								@click="removeStage(index)">
								<template #icon>
									<Delete :size="20" />
								</template>
							</NcButton>
						</div>
					</template>
				</Draggable>
			</div>
		</div>

		<template #actions>
			<NcButton @click="$emit('cancel')">
				{{ t('pipelinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="!isValid || saving"
				@click="onSave">
				{{ isEdit ? t('pipelinq', 'Save') : t('pipelinq', 'Create') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import draggable from 'vuedraggable'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import {
	pipelineMappingsPayload,
	pipelineStagesPayload,
} from '../services/pipelinePayload.js'
import { itemsInStage, moveItems, stageToMoveTo } from '../services/stageRemoval.js'
import { getViews } from '../services/viewService.js'
import { useObjectStore } from '../store/modules/object.js'

/**
 * @param {(string|number|null|undefined)} value A stage field.
 * @return {boolean} Whether it is set: not null, undefined or ''.
 */
function isSet(value) {
	return value != null && value !== ''
}

/**
 * @param {object} stage A stage.
 * @return {boolean} Whether it has no name.
 */
function hasNoName(stage) {
	return !stage.name || !stage.name.trim()
}

/**
 * @param {object} stage A stage.
 * @return {boolean} Whether it is a Won stage that is not closed.
 */
function isOpenWon(stage) {
	return stage.isWon && !stage.isClosed
}

/**
 * @param {object} stage A stage.
 * @return {boolean} Whether its probability is set and outside 0 to 100.
 */
function hasBadProbability(stage) {
	return (
		isSet(stage.probability)
		&& (Number(stage.probability) < 0 || Number(stage.probability) > 100)
	)
}

/**
 * @param {object} stage A stage.
 * @return {boolean} Whether an open stage carries a limit that is not a whole number of 1 or more.
 */
function hasBadLimit(stage) {
	return (
		!stage.isClosed
		&& isSet(stage.maxItems)
		&& (!Number.isInteger(Number(stage.maxItems)) || Number(stage.maxItems) < 1)
	)
}

/**
 * The checks of one stage, in order: the field an error belongs to, the
 * check that finds it, and the error.
 */
const STAGE_CHECKS = [
	['name', hasNoName, () => t('pipelinq', 'Stage name is required')],
	[
		'isWon',
		isOpenWon,
		() => t('pipelinq', 'A Won stage must also be marked as Closed'),
	],
	[
		'probability',
		hasBadProbability,
		() => t('pipelinq', 'Probability must be between 0 and 100'),
	],
	[
		'maxItems',
		hasBadLimit,
		() => t('pipelinq', 'A limit is a whole number of 1 or more'),
	],
]

/**
 * @param {object} stage A stage.
 * @return {(object|null)} The stage's errors by field, or null when it is fine.
 */
function stageErrorsOf(stage) {
	const errors = {}
	for (const [field, fails, message] of STAGE_CHECKS) {
		if (fails(stage)) {
			errors[field] = message()
		}
	}
	return Object.keys(errors).length > 0 ? errors : null
}

export default {
	name: 'PipelineFormDialog',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcSelect,
		NcTextField,
		Draggable: draggable,
		ChevronDown,
		ChevronUp,
		Delete,
		Plus,
	},

	props: {
		pipeline: {
			type: Object,
			default: null,
		},
	},

	emits: ['cancel', 'save'],

	data() {
		return {
			form: {
				title: '',
				description: '',
				viewId: null,
				isDefault: false,
				totalsLabel: '',
				propertyMappings: [],
				stages: [],
			},

			views: [],
			loadingViews: false,
			/** A stage with items waiting for the user to confirm its removal. */
			pendingRemoval: null,
			/** Removed stages whose items move on save: `{ from, items, target }`. */
			stageMoves: [],
			saving: false,
			moveError: '',
		}
	},

	computed: {
		isEdit() {
			return !!this.pipeline
		},

		objectStore() {
			return useObjectStore()
		},

		/**
		 * @return {string} What happens to the items of the stage being removed.
		 * @spec openspec/specs/pipeline/spec.md
		 */
		removalWarning() {
			const { items, target, toNext } = this.pendingRemoval
			return toNext
				? n(
						'pipelinq',
						'This stage has %n item. It will be moved to the new first stage ({stage}).',
						'This stage has %n items. They will be moved to the new first stage ({stage}).',
						items.length,
						{ stage: target.name },
					)
				: n(
						'pipelinq',
						'This stage has %n item. It will be moved to the previous stage ({stage}).',
						'This stage has %n items. They will be moved to the previous stage ({stage}).',
						items.length,
						{ stage: target.name },
					)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-43
		 */
		viewOptions() {
			return this.views.map((v) => ({
				value: v.id || v.uuid,
				label: v.name || v.slug || v.id,
			}))
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-33
		 */
		errors() {
			const errors = {}
			if (!this.form.title.trim()) {
				errors.title = t('pipelinq', 'Pipeline title is required')
			}
			const nonClosedCount = this.form.stages.filter((s) => !s.isClosed).length
			if (this.form.stages.length > 0 && nonClosedCount === 0) {
				errors.stages = t(
					'pipelinq',
					'Pipeline must have at least one non-closed stage',
				)
			}
			return errors
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-42
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-pipeline/tasks.md#task-2.2
		 */
		stageErrors() {
			return this.form.stages.map(stageErrorsOf)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-34
		 */
		isValid() {
			if (Object.keys(this.errors).length > 0) return false
			if (this.stageErrors.some((e) => e !== null)) return false
			if (this.form.stages.length === 0) return false
			return true
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-32
	 */
	async created() {
		if (this.pipeline) {
			this.form = {
				id: this.pipeline.id,
				title: this.pipeline.title || '',
				description: this.pipeline.description || '',
				viewId: this.pipeline.viewId || null,
				isDefault: !!this.pipeline.isDefault,
				totalsLabel: this.pipeline.totalsLabel || '',
				propertyMappings: (this.pipeline.propertyMappings || []).map(
					(m) => ({ ...m }),
				),

				stages: (this.pipeline.stages || [])
					.map((s) => ({ ...s, _storedName: s.name }))
					.sort((a, b) => a.order - b.order),
			}
			// `form.stages` is now the display order (see recomputeOrders): the
			// vuedraggable v4 item slot iterates the bound list rather than a
			// sorted render-time copy, so the incoming array has to be ordered
			// before first paint.
			this.recomputeOrders()
		}
		await this.loadViews()
	},

	methods: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-35
		 */
		async loadViews() {
			this.loadingViews = true
			try {
				this.views = await getViews()
			} catch {
				this.views = []
			}
			this.loadingViews = false
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-30
		 */
		addMapping() {
			this.form.propertyMappings.push({
				schemaSlug: '',
				columnProperty: 'stage',
				totalsProperty: null,
			})
		},

		/**
		 * @param {number} index Index of the property mapping to remove.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-39
		 */
		removeMapping(index) {
			this.form.propertyMappings.splice(index, 1)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-31
		 */
		addStage() {
			const maxOrder = this.form.stages.reduce(
				(max, s) => Math.max(max, s.order),
				-1,
			)
			this.form.stages.push({
				name: '',
				order: maxOrder + 1,
				probability: null,
				isClosed: false,
				isWon: false,
				color: null,
			})
		},

		/**
		 * @param {number} index Index of the stage to remove.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-40
		 */
		removeStage(index) {
			// `index` is now the position in `form.stages`, which recomputeOrders()
			// keeps in display order — no separate sorted-copy lookup needed.
			const stage = this.form.stages[index]
			if (!stage) return undefined
			this.moveError = ''
			// A stage the stored pipeline does not have holds no items yet.
			if (!this.pipeline?.id || !stage._storedName) {
				this.dropStage(stage)
				return undefined
			}
			return this.removeStoredStage(stage, index)
		},

		/**
		 * Remove a stage the stored pipeline has: at once when it is empty,
		 * else after the user confirms where its items go (pipeline 19). A
		 * failed read of its items removes it as before.
		 *
		 * @param {object} stage The stage.
		 * @param {number} index Its position.
		 * @return {Promise<void>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async removeStoredStage(stage, index) {
			const items = await itemsInStage(
				this.objectStore,
				this.pipeline,
				stage._storedName,
			).catch(() => [])
			const target = stageToMoveTo(this.form.stages, index)
			if (items.length > 0 && target) {
				this.pendingRemoval = { stage, items, target, toNext: index === 0 }
				return
			}
			this.dropStage(stage)
		},

		/**
		 * The user confirmed: the stage goes, and its items move on save.
		 *
		 * @spec openspec/specs/pipeline/spec.md
		 */
		confirmRemoval() {
			const { stage, items, target } = this.pendingRemoval
			this.pendingRemoval = null
			this.stageMoves.push({ from: stage, items, target })
			this.dropStage(stage)
		},

		/**
		 * Take a stage off the form. Items already bound for it follow it to
		 * where its own items go.
		 *
		 * @param {object} stage The stage.
		 */
		dropStage(stage) {
			const own = this.stageMoves.find((move) => move.from === stage)
			for (const move of this.stageMoves) {
				if (move.target === stage && own) {
					move.target = own.target
				}
			}
			this.form.stages.splice(this.form.stages.indexOf(stage), 1)
			this.recomputeOrders()
		},

		/**
		 * @param {object} stage The stage to move.
		 * @param {number} direction -1 to move earlier, 1 to move later.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-36
		 */
		moveStage(stage, direction) {
			const stages = this.form.stages
			const currentIndex = stages.indexOf(stage)
			const targetIndex = currentIndex + direction

			if (
				currentIndex === -1
				|| targetIndex < 0
				|| targetIndex >= stages.length
			)
				return

			// Move the element itself, then renumber. Previously this swapped only
			// the `order` fields and relied on a sorted render-time copy; now that
			// the item slot iterates `form.stages` directly, the array position IS
			// the display position.
			stages.splice(targetIndex, 0, stages.splice(currentIndex, 1)[0])
			this.recomputeOrders()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-38
		 */
		recomputeOrders() {
			// The array position is the display order: the item slot of
			// vuedraggable v4 iterates the bound list, so `order` follows the
			// array, and `stageErrors[index]` lines up with the row it is shown on.
			this.form.stages.forEach((stage, i) => {
				stage.order = i
			})
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-37
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async onSave() {
			if (!this.isValid || this.saving) return
			this.saving = true
			this.moveError = ''
			try {
				for (const move of this.stageMoves) {
					const target = {
						name: move.target.name,
						order: move.target.order,
					}
					if (!(await moveItems(this.objectStore, move.items, target))) {
						this.moveError = t(
							'pipelinq',
							'The items of stage {stage} could not be moved; the pipeline is not saved.',
							{ stage: move.from.name },
						)
						return
					}
				}
				this.stageMoves = []
			} finally {
				this.saving = false
			}

			const data = {
				...this.form,
				propertyMappings: pipelineMappingsPayload(
					this.form.propertyMappings,
				),

				stages: pipelineStagesPayload(this.form.stages),
			}

			this.$emit('save', data)
		},
	},
}
</script>

<style scoped lang="scss">
@use '../assets/scss/shared-rules.scss' as *;

.pipeline-form {
	padding: 24px;
}

.form-section:not(:last-child) {
	margin-bottom: 24px;
}

.form-group {
	margin-bottom: 12px;
}

.form-row {
	display: flex;
	gap: 16px;
	align-items: flex-start;
}

.form-row .form-group {
	flex: 1;
}

.help-text {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	display: block;
	margin-top: 4px;
}

/* Property Mappings */
.mappings-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 8px;
}

.mappings-header h4 {
	margin: 0;
}

.mapping-help {
	margin-bottom: 12px;
}

.mappings-empty {
	@include dashed-empty-state;
}

.mappings-list {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.mapping-row {
	@include bordered-row;
}

.mapping-fields {
	display: flex;
	gap: 8px;
	flex: 1;
	min-width: 0;
}

.mapping-field {
	flex: 1;
}

.mapping-delete {
	flex-shrink: 0;
	align-self: center;
}

/* Stages */
.stages-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 12px;
}

.stages-header h4 {
	margin: 0;
}

.stages-empty {
	@include dashed-empty-state;
}

.stage-removal {
	margin: 8px 0;
	padding: 12px;
	border: 1px solid var(--color-warning);
	border-radius: var(--border-radius-large);
	background: var(--color-warning-element-light, var(--color-background-hover));
}

.stage-removal__actions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
	margin-top: 8px;
}

.stages-list {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.stage-row {
	@include bordered-row;
}

.stage-order {
	display: flex;
	align-items: center;
	gap: 4px;
	flex-shrink: 0;
	padding-top: 4px;
}

.drag-handle {
	cursor: grab;
	font-size: 16px;
	color: var(--color-text-maxcontrast);
	user-select: none;
	padding: 2px 4px;
}

.drag-handle:active {
	cursor: grabbing;
}

.stage-reorder-buttons {
	display: flex;
	flex-direction: column;
}

.order-number {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	min-width: 16px;
	text-align: center;
}

.stage-fields {
	display: flex;
	gap: 8px;
	flex: 1;
	min-width: 0;
}

.stage-name-field {
	flex: 2;
}

.stage-probability-field,
.stage-limit-field {
	flex: 1;
	max-width: 120px;
}

.stage-color-field {
	display: flex;
	flex-direction: column;
	gap: 2px;
	flex-shrink: 0;
}

.stage-color-field label {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.stage-color-field input[type='color'] {
	width: 32px;
	height: 32px;
	padding: 0;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	cursor: pointer;
}

.stage-flags {
	display: flex;
	flex-direction: column;
	gap: 4px;
	flex-shrink: 0;
}

.stage-delete {
	flex-shrink: 0;
	align-self: center;
}

.error-text {
	color: var(--color-error);
	font-size: 12px;
	display: block;
	margin-top: 4px;
}
</style>
