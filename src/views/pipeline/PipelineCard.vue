<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<template>
	<div
		class="pipeline-card"
		:class="{
			'pipeline-card--overdue': isOverdue,
			'pipeline-card--board': boardLook,
			'pipeline-card--stale': boardLook && isStaleItem,
		}"
		role="group"
		tabindex="-1"
		@click="$emit('open', item, $event)"
		@auxclick="$emit('open', item, $event)"
		@keydown.enter="openOnEnter"
		@keydown.space="openOnSpace">
		<!-- The card is a group, not a button: it holds the menu and the score
		     badge, and a button may not hold other controls (WCAG 4.1.2,
		     #4428). Its title is the one Tab stop that opens it; a click
		     anywhere else on the card still opens it for the mouse. -->
		<!-- Header: what it is and what it is called, with its menu in the row
		     so nothing can slide underneath it. -->
		<div class="pipeline-card__header">
			<span
				v-if="!boardLook"
				class="entity-badge"
				:class="'badge--' + entityType">
				{{ entityType.toUpperCase().slice(0, 4) }}
			</span>
			<span
				v-if="!boardLook && item.priority && item.priority !== 'normal'"
				class="priority-indicator"
				:class="'priority--' + item.priority"
				role="img"
				:aria-label="getPriorityLabel(item.priority)"
				:title="getPriorityLabel(item.priority)" />
			<button type="button" class="pipeline-card__title">
				{{ item.title }}
			</button>
			<div
				class="pipeline-card__menu"
				@click.stop
				@auxclick.stop
				@keydown.stop>
				<NcActions
					:forceMenu="true"
					:inline="0"
					:aria-label="t('pipelinq', 'Card actions')">
					<NcActionButton @click="openMoveMenu">
						<template #icon>
							<ArrowRightThick :size="18" />
						</template>
						{{ t('pipelinq', 'Move to stage') }}
					</NcActionButton>
					<NcActionButton @click="openAssignMenu">
						<template #icon>
							<AccountPlus :size="18" />
						</template>
						{{ t('pipelinq', 'Assign') }}
					</NcActionButton>
					<NcActionButton @click="openPriorityMenu">
						<template #icon>
							<Flag :size="18" />
						</template>
						{{ t('pipelinq', 'Priority') }}
					</NcActionButton>
				</NcActions>
			</div>
		</div>

		<!-- Board look (PqPipeline): the value, the chance in the stage's tint,
		     and under a rule the days in the stage and the owner's initials. -->
		<template v-if="boardLook">
			<span v-if="item.value" class="pipeline-card__value">{{
				formatMoney(item.value)
			}}</span>
			<span
				v-if="chance !== null"
				class="pipeline-card__chance"
				:style="stageColor ? { '--pipeline-stage-color': stageColor } : null"
				data-testid="pipeline-card-chance">
				{{ t('pipelinq', '{percent}% chance', { percent: chance }) }}
			</span>
			<!-- The board draws the lead's score band and points under the chance. -->
			<LeadScoreBadge v-if="entityType === 'lead'" :lead="item" compact />
			<div class="pipeline-card__foot">
				<span
					class="pipeline-card__age"
					:class="{ 'pipeline-card__age--stale': isStaleItem }">
					{{
						n(
							'pipelinq',
							'%n day in stage',
							'%n days in stage',
							daysInStage,
						)
					}}
				</span>
				<span
					v-if="ownerInitials"
					class="pipeline-card__owner"
					:title="ownerName"
					data-testid="pipeline-card-owner"
					>{{ ownerInitials }}</span
				>
			</div>
		</template>

		<!-- Details: wraps onto more lines rather than pushing into the header. -->
		<div v-else-if="hasMeta" class="pipeline-card__meta">
			<span v-if="item.value" class="card-meta">
				{{ formatNumber(item.value) }}
			</span>
			<LeadScoreBadge v-if="entityType === 'lead'" :lead="item" compact />
			<span v-if="item.assignee" class="card-assignee">
				{{ item.assignee }}
			</span>
			<span v-if="daysInStage > 0" class="aging-badge" :class="agingClass">
				{{ agingLabel }} {{ t('pipelinq', 'in stage') }}
			</span>
			<span
				v-if="isStaleItem"
				class="stale-badge"
				:title="
					n(
						'pipelinq',
						'No activity for over {days} day',
						'No activity for over {days} days',
						staleThreshold,
						{
							days: staleThreshold,
						},
					)
				">
				{{ daysAge }}d {{ t('pipelinq', 'stale') }}
			</span>
			<span
				v-if="item.expectedCloseDate"
				class="card-date"
				:class="{ 'card-date--overdue': isOverdue }">
				<ClockAlert v-if="isOverdue" :size="14" class="card-date__icon" />
				{{ formatDate(item.expectedCloseDate) }}
			</span>
		</div>

		<!-- Sub-menus rendered as dialogs when activated; each lives in its own
		     file under src/dialogs/ per ADR-004 (modal-isolation). -->
		<StagePickerDialog
			v-if="moveMenuOpen"
			:stages="stages"
			@close="moveMenuOpen = false"
			@select="onPickStage" />

		<AssigneePickerDialog
			v-if="assignMenuOpen"
			:options="userOptions"
			:assignee="pickedAssignee"
			@close="assignMenuOpen = false"
			@select="onPickAssignee" />

		<PriorityPickerDialog
			v-if="priorityMenuOpen"
			:options="priorityOptions"
			:current="item.priority"
			@close="priorityMenuOpen = false"
			@select="onPickPriority" />
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcActionButton, NcActions } from '@nextcloud/vue'
import AccountPlus from 'vue-material-design-icons/AccountPlus.vue'
import ArrowRightThick from 'vue-material-design-icons/ArrowRightThick.vue'
import ClockAlert from 'vue-material-design-icons/ClockAlert.vue'
import Flag from 'vue-material-design-icons/Flag.vue'
import LeadScoreBadge from '../../components/leadScore/LeadScoreBadge.vue'
import AssigneePickerDialog from '../../dialogs/AssigneePickerDialog.vue'
import PriorityPickerDialog from '../../dialogs/PriorityPickerDialog.vue'
import StagePickerDialog from '../../dialogs/StagePickerDialog.vue'
import {
	formatDate as formatLocaleDate,
	formatMoney,
	formatNumber,
} from '../../services/localeUtils.js'
import {
	formatAge,
	getAgingClass,
	getDaysAge,
	getDaysInStage,
	getStaleThreshold,
	resolveObjectType,
} from '../../services/pipelineUtils.js'
import {
	getPriorityColor,
	getPriorityLabel,
	getStatusLabel,
} from '../../services/requestStatus.js'
import {
	cachedUserDisplayName,
	initialsOf,
	listAssignableUserIds,
} from '../../services/userDisplayName.js'
import { useObjectStore } from '../../store/modules/object.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * Whether a value is missing: null, undefined or ''.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isBlankValue(value) {
	return value === null || value === undefined || value === ''
}

/**
 * A value as a whole number, or null when it is not a finite number.
 *
 * @param {unknown} value The value.
 * @return {number|null} The rounded number.
 */
function roundedFinite(value) {
	const number = Number(value)
	return Number.isFinite(number) ? Math.round(number) : null
}

/**
 * Whether a lead is won, lost or in a closed stage.
 *
 * @param {object} lead The lead.
 * @param {Array<object>} stages The pipeline's stages.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-40
 */
function isSettledLead(lead, stages) {
	if (lead.status === 'won' || lead.status === 'lost') {
		return true
	}
	// Cards in stages flagged isClosed never show overdue
	const currentStage = stages.find((s) => s.name === lead.stage)
	return Boolean(currentStage && currentStage.isClosed)
}

/**
 * Whether an open lead is past its expected close date.
 *
 * @param {object} lead The lead.
 * @param {Array<object>} stages The pipeline's stages.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-40
 */
function isLeadOverdue(lead, stages) {
	if (!lead.expectedCloseDate || isSettledLead(lead, stages)) {
		return false
	}
	return new Date(lead.expectedCloseDate) < new Date()
}

const TERMINAL_REQUEST_STATUSES = ['completed', 'rejected', 'converted']

/**
 * Whether a request is completed, rejected or converted.
 *
 * @param {object} request The request.
 * @return {boolean}
 * @spec openspec/specs/pipeline-insights/spec.md#requirement-overdue-item-highlighting-v1
 */
function isTerminalRequest(request) {
	return TERMINAL_REQUEST_STATUSES.includes(
		String(request.status || '').toLowerCase(),
	)
}

/**
 * Whether an open request is more than 30 days old. A completed, rejected or
 * converted request is never overdue.
 *
 * @param {object} request The request.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-40
 * @spec openspec/specs/pipeline-insights/spec.md#requirement-overdue-item-highlighting-v1
 */
function isRequestOverdue(request) {
	// `requestedAt` became `occurredAt` on the ticket supertype.
	if (!request.occurredAt) {
		return false
	}
	// A request that is already completed, rejected or converted is never overdue.
	if (isTerminalRequest(request)) {
		return false
	}
	const daysSince = Math.floor(
		(Date.now() - new Date(request.occurredAt).getTime()) / 86400000,
	)
	return daysSince > 30
}

export default {
	name: 'PipelineCard',
	components: {
		NcActions,
		NcActionButton,
		StagePickerDialog,
		AssigneePickerDialog,
		PriorityPickerDialog,
		LeadScoreBadge,
		ArrowRightThick,
		AccountPlus,
		Flag,
		ClockAlert,
	},

	props: {
		item: {
			type: Object,
			required: true,
		},

		entityType: {
			type: String,
			default: 'lead',
		},

		stages: {
			type: Array,
			default: () => [],
		},

		columnProperty: {
			type: String,
			default: 'stage',
		},

		/** Draw the board look's card (PqPipeline). */
		boardLook: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['open', 'refresh'],

	data() {
		return {
			users: [],
			selectedStage: null,
			selectedAssignee: null,
			moveMenuOpen: false,
			assignMenuOpen: false,
			priorityMenuOpen: false,
			pickedAssignee: null,
			/** The owner's display name, once looked up (board look). */
			ownerName: '',
		}
	},

	computed: {
		/**
		 * The card's stage, from the pipeline's stages.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		cardStage() {
			const name = this.item[this.columnProperty] ?? this.item.stage
			return this.stages.find((stage) => stage.name === name) || null
		},

		/**
		 * The win chance the card shows: the lead's `winProbability` (its
		 * chance decayed by how long it stood still), else its own
		 * probability, else its stage's.
		 *
		 * @return {number|null}
		 * @spec openspec/changes/lead-win-probability-recency/specs/lead-scoring-win-probability/spec.md#requirement-win-probability-is-surfaced-on-the-pipeline-list-and-deal-detail
		 */
		chance() {
			if (this.entityType !== 'lead') return null
			const decayed = isBlankValue(this.item.winProbability)
				? null
				: roundedFinite(this.item.winProbability)
			if (decayed !== null) {
				return decayed
			}
			const own = isBlankValue(this.item.probability)
				? null
				: roundedFinite(this.item.probability)
			if (own !== null) {
				return own
			}
			return this.cardStage ? roundedFinite(this.cardStage.probability) : null
		},

		/**
		 * @return {string} The stage's colour, or ''.
		 * @spec openspec/specs/pipeline/spec.md
		 */
		stageColor() {
			return this.cardStage?.color || ''
		},

		/**
		 * @return {string} The owner's initials (board look).
		 * @spec openspec/specs/pipeline/spec.md
		 */
		ownerInitials() {
			return initialsOf(this.ownerName || this.item.assignee || '')
		},

		/**
		 * Whether the details row has anything to show.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		hasMeta() {
			return !!(
				this.item.value
				|| this.item.assignee
				|| this.daysInStage > 0
				|| this.isStaleItem
				|| this.item.expectedCloseDate
			)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-42
		 */
		objectStore() {
			return useObjectStore()
		},

		/**
		 * The registered OpenRegister object type behind this card's *logical*
		 * `entityType`, plus the `ticketType` discriminator when that logical type
		 * is one of the three subtypes folded into the `ticket` supertype
		 * (unify-ticket-supertype). `entityType` stays logical so the badge, the
		 * overdue rule and the board's routing keep working unchanged.
		 *
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-unified-tickets-workspace
		 */
		resolvedType() {
			return resolveObjectType(this.entityType)
		},

		/**
		 * Pinia settings store — holds the stale-threshold configuration
		 * surfaced through the existing settings endpoint.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		settingsStore() {
			return useSettingsStore()
		},

		/**
		 * Resolved stale threshold (days) from settings; defaults to 14 if
		 * the store hasn't been initialised yet.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		staleThreshold() {
			return getStaleThreshold(this.settingsStore.config)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-36
		 */
		currentColumnValue() {
			return this.item[this.columnProperty] || ''
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-40
		 * @spec openspec/specs/lead-management/spec.md
		 */
		isOverdue() {
			if (this.entityType === 'lead') {
				return isLeadOverdue(this.item, this.stages)
			}
			if (this.entityType === 'request') {
				return isRequestOverdue(this.item)
			}
			return false
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-37
		 */
		daysAge() {
			return getDaysAge(this.item)
		},

		/**
		 * Days in the current stage, counted from the stage change.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		daysInStage() {
			return getDaysInStage(this.item)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-34
		 */
		agingClass() {
			return getAgingClass(this.daysInStage)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-35
		 */
		agingLabel() {
			return formatAge(this.daysInStage)
		},

		/**
		 * Stale = no activity for `staleThreshold` days. Driven by the
		 * settings store, not a hardcoded constant.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		isStaleItem() {
			if (this.entityType !== 'lead') return false
			return this.daysAge >= this.staleThreshold
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-46
		 */
		stageOptions() {
			return this.stages.map((s) => s.name)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-47
		 */
		userOptions() {
			return this.users
		},

		/**
		 * Priority levels exposed in the quick action menu.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		priorityOptions() {
			return [
				{ value: 'low', label: t('pipelinq', 'Low') },
				{ value: 'normal', label: t('pipelinq', 'Normal') },
				{ value: 'high', label: t('pipelinq', 'High') },
				{ value: 'urgent', label: t('pipelinq', 'Urgent') },
			]
		},
	},

	watch: {
		currentColumnValue: {
			immediate: true,
			/**
			 * @param {object} val The incoming value.
			 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-39
			 */
			handler(val) {
				this.selectedStage = val || null
			},
		},

		'item.assignee': {
			immediate: true,
			/**
			 * @param {object} val The incoming value.
			 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-39
			 */
			handler(val) {
				this.selectedAssignee = val || null
				this.loadOwnerName(val)
			},
		},

		boardLook() {
			this.loadOwnerName(this.item.assignee)
		},
	},

	methods: {
		formatMoney,
		formatNumber,

		/**
		 * The board look shows the owner's initials from the display name.
		 *
		 * @param {string} uid The assignee's uid.
		 * @return {Promise<void>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async loadOwnerName(uid) {
			this.ownerName = ''
			if (!this.boardLook || !uid) return
			const name = await cachedUserDisplayName(uid)
			if (this.item.assignee === uid) {
				this.ownerName = name
			}
		},

		getPriorityLabel,
		getPriorityColor,
		getStatusLabel,

		/**
		 * Enter on the title opens the card with the keydown itself, so a
		 * modified Enter still reaches openRowTarget. The title button's own
		 * click is prevented, or the card would open twice.
		 *
		 * @param {KeyboardEvent} event The keydown.
		 * @spec openspec/specs/pipeline/spec.md#requirement-kanban-board-view-mvp
		 * @spec openspec/specs/accessibility-conformance/spec.md#requirement-the-back-office-is-checked-for-wcag-21-aa-on-every-nightly-run-req-pas-001
		 */
		openOnEnter(event) {
			this.$emit('open', this.item, event)
			event.preventDefault()
		},

		/**
		 * Space opens the card like Enter. Its scroll is prevented only after
		 * the open, so a modified Space still reaches openRowTarget unhandled.
		 *
		 * @param {KeyboardEvent} event The keydown.
		 * @spec openspec/specs/pipeline/spec.md#requirement-kanban-board-view-mvp
		 */
		openOnSpace(event) {
			this.$emit('open', this.item, event)
			event.preventDefault()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-41
		 */
		async loadUsers() {
			this.users = await listAssignableUserIds()
		},

		/**
		 * Copy the card's item into a save payload: drop the board-only `_` keys
		 * and re-assert the `ticketType` discriminator when this card is a ticket
		 * subtype, so a PUT can never strip it (unify-ticket-supertype).
		 *
		 * @return {object} Payload for objectStore.saveObject().
		 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
		 */
		buildSavePayload() {
			const updated = { ...this.item }
			delete updated._entityType
			delete updated._schemaSlug
			if (this.resolvedType.ticketType && !updated.ticketType) {
				updated.ticketType = this.resolvedType.ticketType
			}
			return updated
		},

		/**
		 * @param {string} newStage The stage the card was moved to.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-45
		 */
		async onStageChange(newStage) {
			if (!newStage || newStage === this.currentColumnValue) return
			try {
				const updated = this.stageMovePayload(newStage)
				await this.objectStore.saveObject(
					this.resolvedType.objectType,
					updated,
				)
				showSuccess(
					t('pipelinq', 'Lead moved to {stage}', { stage: newStage }),
				)
				this.$emit('refresh')
			} catch {
				this.selectedStage = this.currentColumnValue
				showError(t('pipelinq', 'Failed to move lead. Please try again.'))
			}
		},

		/**
		 * The card moved to another stage, with that stage's order when the
		 * board columns are stages and the stage has one.
		 *
		 * @param {string} newStage The stage moved to.
		 * @return {object} The object to save.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-35
		 */
		stageMovePayload(newStage) {
			const updated = this.buildSavePayload()
			updated[this.columnProperty] = newStage
			const targetStage = this.stages.find((s) => s.name === newStage)
			if (
				targetStage
				&& typeof targetStage.order === 'number'
				&& this.columnProperty === 'stage'
			) {
				updated.stageOrder = targetStage.order
			}
			return updated
		},

		/**
		 * @param {string} newAssignee Nextcloud uid of the new assignee.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-43
		 */
		async onAssignChange(newAssignee) {
			if (newAssignee === this.item.assignee) return
			try {
				const updated = this.buildSavePayload()
				updated.assignee = newAssignee || ''
				await this.objectStore.saveObject(
					this.resolvedType.objectType,
					updated,
				)
				showSuccess(t('pipelinq', 'Assignee updated'))
				this.$emit('refresh')
			} catch {
				this.selectedAssignee = this.item.assignee
				showError(t('pipelinq', 'Failed to update assignee.'))
			}
		},

		/**
		 * Open the move-to-stage dialog.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		openMoveMenu() {
			this.moveMenuOpen = true
		},

		/**
		 * Open the assignee picker dialog.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		openAssignMenu() {
			this.pickedAssignee = this.item.assignee || null
			this.assignMenuOpen = true
			this.loadUsers()
		},

		/**
		 * Open the priority picker dialog.
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		openPriorityMenu() {
			this.priorityMenuOpen = true
		},

		/**
		 * Handle stage selection from the move dialog.
		 *
		 * @param {object} stage The selected stage.
		 * @spec openspec/specs/lead-management/spec.md
		 */
		async onPickStage(stage) {
			this.moveMenuOpen = false
			await this.onStageChange(stage.name)
		},

		/**
		 * Handle assignee selection from the assign dialog.
		 *
		 * @param {string|null} uid The selected user id.
		 * @spec openspec/specs/lead-management/spec.md
		 */
		async onPickAssignee(uid) {
			this.assignMenuOpen = false
			await this.onAssignChange(uid)
		},

		/**
		 * Handle priority selection from the priority dialog. Wraps store
		 * writes in try/catch with user-visible feedback per REQ-LM-001.
		 *
		 * @param {string} priority The chosen priority.
		 * @spec openspec/specs/lead-management/spec.md
		 */
		async onPickPriority(priority) {
			this.priorityMenuOpen = false
			if (priority === this.item.priority) return
			try {
				const updated = this.buildSavePayload()
				updated.priority = priority
				await this.objectStore.saveObject(
					this.resolvedType.objectType,
					updated,
				)
				showSuccess(t('pipelinq', 'Priority updated'))
				this.$emit('refresh')
			} catch {
				showError(t('pipelinq', 'Failed to update priority.'))
			}
		},

		/**
		 * @param {string} dateStr The stored date.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-40
		 */
		formatDate(dateStr) {
			return formatLocaleDate(dateStr)
		},
	},
}
</script>

<style scoped>
.pipeline-card {
	position: relative;
	background: var(--color-main-background);
	border-radius: var(--border-radius);
	padding: 8px;
	cursor: grab;
	transition: background 0.15s;
}

.pipeline-card:hover {
	background: var(--color-background-hover);
}

/* A late card (overdue, or on the board look also stale) is outlined in a
   tint of the error colour all round. No one-side accent stripe: a stripe on
   a rounded card curls round the corner (fleet rule, 5 Dec 2026). The ring is
   an inset shadow, so it adds no width and moves nothing. */
.pipeline-card--overdue {
	box-shadow: inset 0 0 0 1px
		color-mix(
			in srgb,
			var(--color-element-error, var(--color-error)) 30%,
			var(--color-main-background)
		);
}

/* Board look (PqPipeline): a white card on the grey column, the title
   15px bold, the value, the chance in the stage's tint, and under a rule the
   days in the stage and the owner's 24px chip. A stale lead is outlined red. */
.pipeline-card--board {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
	padding: 14px 14px 12px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
}

.pipeline-card--board:hover {
	background: var(--color-main-background);
	border-color: var(--color-border-maxcontrast);
}

/* Board look (PqPipeline): a late card, overdue or stale alike, keeps its
   1px border and takes the error tint the board draws (#ebb3b0 on white). */
.pipeline-card--board.pipeline-card--overdue,
.pipeline-card--board.pipeline-card--stale {
	border-color: color-mix(
		in srgb,
		var(--color-element-error, var(--color-error)) 30%,
		var(--color-main-background)
	);
	box-shadow: none;
}

.pipeline-card--board .pipeline-card__header {
	align-self: stretch;
	align-items: flex-start;
}

.pipeline-card--board .pipeline-card__title {
	font-size: 15px;
	font-weight: 700;
	line-height: 20px;
	white-space: normal;
}

.pipeline-card__value {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.pipeline-card__chance {
	--pipeline-stage-color: var(--color-primary-element);
	padding: 2px 8px;
	border-radius: 10px;
	background: color-mix(
		in srgb,
		var(--pipeline-stage-color) 14%,
		var(--color-main-background)
	);
	color: color-mix(
		in srgb,
		var(--pipeline-stage-color) 70%,
		var(--color-main-text)
	);
	font-size: 13px;
	font-weight: 600;
}

.pipeline-card__foot {
	display: flex;
	align-self: stretch;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-top: 4px;
	padding-top: 10px;
	border-top: 1px solid var(--color-border);
}

.pipeline-card__age {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.pipeline-card__age--stale {
	color: var(--color-error-text, var(--color-error));
	font-weight: 700;
}

.pipeline-card__owner {
	display: inline-flex;
	flex: none;
	align-items: center;
	justify-content: center;
	width: 24px;
	height: 24px;
	border-radius: 50%;
	background: var(--color-background-hover);
	color: var(--cn-board-text-soft, var(--color-main-text));
	font-size: 11px;
	font-weight: 700;
}

/* The board draws the owner as a 26px chip in the light primary. */
.pipeline-card--board .pipeline-card__owner {
	width: 26px;
	height: 26px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.pipeline-card__menu {
	flex-shrink: 0;
	margin-block: -6px;
	margin-inline-end: -4px;
}

.stale-badge {
	font-size: 10px;
	font-weight: 600;
	padding: 0 5px;
	border-radius: 3px;
	flex-shrink: 0;
	background: var(--color-warning, #f59e0b);
	color: var(--color-primary-text, #fff);
}

.card-date__icon {
	margin-inline-end: 2px;
	vertical-align: middle;
}

.pipeline-card__header {
	display: flex;
	align-items: center;
	gap: 6px;
	min-height: 24px;
}

.pipeline-card__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px 8px;
	margin-top: 4px;
}

.entity-badge {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	padding: 1px 5px;
	border-radius: 3px;
	font-size: 9px;
	font-weight: 700;
	letter-spacing: 0.5px;
	flex-shrink: 0;
	line-height: 1;
}

.badge--lead {
	background: var(--color-primary-element-light, #dbeafe);
	color: var(--color-primary-element-light-text, #1d4ed8);
}

.badge--request {
	background: var(--color-warning-light, #ffedd5);
	color: var(--color-warning-text, #c2410c);
}

.pipeline-card__title {
	flex: 1;
	font-size: 13px;
	font-weight: 500;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	min-width: 0;
}

/* The title is the card's button (#4428); it keeps the look of the text it
   replaced, not Nextcloud's button look. */
.pipeline-card .pipeline-card__title,
.pipeline-card .pipeline-card__title:hover,
.pipeline-card .pipeline-card__title:active {
	appearance: none;
	margin: 0;
	padding: 0;
	min-height: 0;
	height: auto;
	border: none;
	border-radius: var(--border-radius-small);
	background: none;
	color: inherit;
	font-family: inherit;
	text-align: start;
	cursor: pointer;
}

.pipeline-card .pipeline-card__title:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.priority-indicator {
	width: 6px;
	height: 6px;
	border-radius: 50%;
	flex-shrink: 0;
}

.priority--high {
	background: var(--color-element-warning, var(--color-warning));
}

.priority--urgent {
	background: var(--color-element-error, var(--color-error));
}

.card-meta {
	font-size: 11px;
	font-weight: 600;
	color: var(--color-text-light);
	flex-shrink: 0;
	white-space: nowrap;
}

.card-assignee {
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	max-width: 60px;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	flex-shrink: 0;
}

.aging-badge {
	font-size: 10px;
	font-weight: 600;
	padding: 0 4px;
	border-radius: 3px;
	flex-shrink: 0;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-dark);
}

.aging-badge.aging-warning {
	color: var(--color-warning-text, #92400e);
	background: var(--color-warning-light, #fef3c7);
}

.aging-badge.aging-alert {
	color: var(--color-error-text, #991b1b);
	background: var(--color-error-light, #fee2e2);
}

.card-date {
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	flex-shrink: 0;
	white-space: nowrap;
}

.card-date--overdue {
	color: var(--color-text-error);
	font-weight: 600;
}

.pipeline-card__actions {
	display: flex;
	gap: 4px;
	margin-top: 6px;
}

.quick-select {
	flex: 1;
	min-width: 0;
}

.quick-select :deep(.vs__dropdown-toggle) {
	min-height: 24px;
	font-size: 11px;
	border-color: transparent;
	background: transparent;
}

.quick-select :deep(.vs__dropdown-toggle:hover) {
	border-color: var(--color-border);
}

.quick-select :deep(.vs__search) {
	font-size: 11px;
}

.quick-select :deep(.vs__selected) {
	font-size: 11px;
}

@media (prefers-reduced-motion: reduce) {
	.pipeline-card {
		transition: none;
	}
}
</style>
