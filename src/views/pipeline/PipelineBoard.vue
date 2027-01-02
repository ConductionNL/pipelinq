<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<template>
	<div
		class="pipeline-board"
		:class="lookClass"
		data-walkthrough-id="pipeline-board">
		<CnPageHeader
			:title="t('pipelinq', 'Pipeline')"
			:description="headerCountLine">
			<template #extra>
				<NcButton
					variant="secondary"
					:disabled="filteredItems.length === 0"
					data-testid="pipeline-download"
					@click="downloadLeads">
					<template #icon>
						<Download :size="18" />
					</template>
					{{ t('pipelinq', 'Download') }}
				</NcButton>
				<CnBuildiqEditButton />
				<NcButton
					variant="primary"
					data-testid="pipeline-new-lead"
					@click="showLeadCreate = true">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('pipelinq', 'New lead') }}
				</NcButton>
			</template>
		</CnPageHeader>
		<LeadCreateDialog
			v-if="showLeadCreate"
			@close="showLeadCreate = false"
			@created="onLeadCreated" />
		<!-- Board look (PqPipeline): row 1 the chips, Filter and the view
		     switch; row 2 the pipeline, the search, the pipeline's settings
		     and the column choice; row 3 the hint and the active filters. -->
		<CnActionsBar
			v-if="isBoard"
			layout="board"
			class="pipeline-board__toolbar"
			data-testid="pipeline-toolbar"
			:viewMode="viewMode === 'list' ? 'table' : 'board'"
			:availableViewModes="['table', 'board']"
			:viewSwitch="['table', 'cards', 'board', 'map']"
			:viewModeLinks="viewModeLinks"
			:disabledViewModes="['map']"
			:activeFilterChips="activeFilterChips"
			:showAdd="false"
			:showActionsMenu="false"
			:showCount="false"
			:showBuildiqButton="false"
			:selectable="false"
			:showMassImport="false"
			:showMassExport="false"
			:showMassCopy="false"
			:showMassDelete="false"
			@viewModeChange="
				(mode) => (viewMode = mode === 'table' ? 'list' : 'kanban')
			"
			@removeFilter="removeActiveFilter"
			@clearFilters="clearActiveFilters">
			<template #filters>
				<CnQuickFilterBar
					class="pipeline-board__chips"
					v-bind="chipBarBindings"
					@update:activeIndex="setChipIndex" />
			</template>
			<template #filter-menu>
				<NcActions
					class="cn-actions-bar__filter-menu"
					:class="{
						'cn-actions-bar__filter-menu--counted':
							activeFilterChips.length > 0,
					}"
					:style="
						activeFilterChips.length > 0
							? {
									'--cn-filter-menu-count': `&quot;${activeFilterChips.length}&quot;`,
								}
							: null
					"
					:aria-label="filterMenuLabel"
					variant="secondary"
					:forceMenu="true"
					:menuName="t('pipelinq', 'Filter')"
					data-testid="pipeline-filter-menu">
					<template #icon>
						<Tune :size="16" />
					</template>
					<template v-if="hasMultipleSchemas">
						<NcActionCaption :name="t('pipelinq', 'Type')" />
						<NcActionButton
							v-for="option in showFilterOptions"
							:key="option.id"
							type="radio"
							:modelValue="
								(showFilter?.id || showFilter) === option.id
							"
							@click="showFilter = option.id">
							{{ option.label }}
						</NcActionButton>
					</template>
					<NcActionCaption :name="t('pipelinq', 'Order')" />
					<NcActionCheckbox
						:modelValue="scoreOrder"
						@update:modelValue="(value) => (scoreOrder = value)">
						{{ t('pipelinq', 'Highest score first') }}
					</NcActionCheckbox>
				</NcActions>
			</template>
			<template #after-search>
				<label
					class="cn-index-page__board-control"
					data-testid="pipeline-select">
					<span class="cn-index-page__board-control-label">{{
						t('pipelinq', 'Pipeline:')
					}}</span>
					<select
						class="cn-index-page__board-select cn-index-page__board-select--strong"
						:value="selectedPipelineId"
						@change="selectPipeline($event.target.value)">
						<option
							v-for="option in pipelineSelectOptions"
							:key="option.value"
							:value="option.value">
							{{ option.label }}
						</option>
					</select>
				</label>
				<div class="cn-actions-bar__search pipeline-board__search">
					<Magnify :size="18" class="cn-actions-bar__search-icon" />
					<input
						type="search"
						class="cn-actions-bar__search-input"
						:placeholder="t('pipelinq', 'Search the pipeline')"
						:aria-label="t('pipelinq', 'Search the pipeline')"
						:value="searchQuery"
						@input="searchQuery = $event.target.value" />
				</div>
				<button
					type="button"
					class="pipeline-board__settings-link"
					data-testid="pipeline-settings-link"
					:disabled="!selectedPipeline"
					@click="showPipelineForm = true">
					<Cog :size="16" />
					{{ t('pipelinq', 'Pipeline settings') }}
				</button>
				<label
					class="cn-index-page__board-control"
					data-testid="pipeline-columns">
					<span class="cn-index-page__board-control-label">{{
						t('pipelinq', 'Columns:')
					}}</span>
					<select
						class="cn-index-page__board-select cn-index-page__board-select--strong"
						value="stage">
						<option value="stage">
							{{ t('pipelinq', 'stage') }}
						</option>
					</select>
				</label>
				<span class="pipeline-board__toolbar-break" aria-hidden="true" />
				<span v-if="viewMode === 'kanban'" class="cn-index-page__board-hint">
					{{
						t(
							'pipelinq',
							'One column per stage. Drag a lead to change its stage.',
						)
					}}
				</span>
			</template>
		</CnActionsBar>
		<CnQuickFilterBar
			v-if="!isBoard"
			class="pipeline-board__chips"
			v-bind="chipBarBindings"
			@update:activeIndex="setChipIndex" />
		<div v-if="!isBoard" class="pipeline-board__header">
			<div class="pipeline-board__controls">
				<NcSelect
					v-model="selectedPipelineId"
					:options="pipelineSelectOptions"
					:clearable="false"
					label="label"
					:inputLabel="t('pipelinq', 'Select pipeline')"
					:placeholder="t('pipelinq', 'Select pipeline')"
					:reduce="(o) => o.value"
					class="pipeline-selector"
					@update:modelValue="onPipelineChange" />
				<NcSelect
					v-if="hasMultipleSchemas"
					v-model="showFilter"
					:options="showFilterOptions"
					:clearable="false"
					:inputLabel="t('pipelinq', 'Filter by type')"
					class="show-filter" />
				<NcTextField
					:modelValue="searchQuery"
					type="search"
					labelOutside
					:placeholder="t('pipelinq', 'Search pipeline…')"
					:aria-label="t('pipelinq', 'Search pipeline…')"
					class="pipeline-search"
					@update:modelValue="(v) => (searchQuery = v)" />
				<NcCheckboxRadioSwitch
					v-if="viewMode === 'kanban'"
					v-model="scoreOrder"
					type="switch">
					{{ t('pipelinq', 'Highest score first') }}
				</NcCheckboxRadioSwitch>
				<div class="view-toggle">
					<NcButton
						:variant="viewMode === 'kanban' ? 'primary' : 'tertiary'"
						:aria-label="t('pipelinq', 'Kanban view')"
						@click="viewMode = 'kanban'">
						<template #icon>
							<ViewColumn :size="20" />
						</template>
					</NcButton>
					<NcButton
						:variant="viewMode === 'list' ? 'primary' : 'tertiary'"
						:aria-label="t('pipelinq', 'List view')"
						@click="viewMode = 'list'">
						<template #icon>
							<FormatListBulleted :size="20" />
						</template>
					</NcButton>
				</div>
				<NcButton
					variant="tertiary"
					:aria-label="t('pipelinq', 'Pipeline settings')"
					:disabled="!selectedPipeline"
					@click="showPipelineForm = true">
					<template #icon>
						<Cog :size="20" />
					</template>
				</NcButton>
			</div>
		</div>

		<!-- Leads no column shows: their pipeline was deleted or their stage
		     is not one of its stages. They still count in the open pipeline
		     and the forecast, so the board names them (pipelinq review F1). -->
		<NcNoteCard
			v-if="orphanedLeads.length > 0"
			type="warning"
			class="pipeline-board__orphans"
			data-testid="pipeline-orphaned-leads">
			<p>
				{{
					n(
						'pipelinq',
						'%n lead is on no board, because its pipeline or stage no longer exists.',
						'%n leads are on no board, because their pipeline or stage no longer exists.',
						orphanedLeads.length,
					)
				}}
			</p>
			<NcButton
				variant="tertiary"
				:aria-expanded="String(showOrphans)"
				@click="showOrphans = !showOrphans">
				{{
					showOrphans
						? t('pipelinq', 'Hide these leads')
						: t('pipelinq', 'Show these leads')
				}}
			</NcButton>
			<ul v-if="showOrphans" class="pipeline-board__orphan-list">
				<li v-for="entry in orphanedLeads" :key="entry.lead.id">
					<router-link
						:to="{ name: 'LeadDetail', params: { id: entry.lead.id } }">
						{{ entry.lead.title || entry.lead.id }}
					</router-link>
					<span class="pipeline-board__orphan-reason">
						{{
							entry.reason === 'pipeline'
								? t('pipelinq', 'Its pipeline no longer exists.')
								: t(
										'pipelinq',
										'Its stage {stage} is not a stage of its pipeline.',
										{
											stage: entry.lead.stage,
										},
									)
						}}
					</span>
				</li>
			</ul>
		</NcNoteCard>

		<NcLoadingIcon v-if="loading" />

		<div v-else-if="!selectedPipeline" class="pipeline-board__empty">
			<p>{{ t('pipelinq', 'Select a pipeline to view the board') }}</p>
		</div>

		<!-- Kanban view -->
		<div v-else-if="viewMode === 'kanban'" class="pipeline-board__columns">
			<div v-for="stage in openStages" :key="stage.name" class="kanban-column">
				<div
					class="kanban-column__header"
					:style="
						stage.color ? { '--kanban-column-accent': stage.color } : {}
					">
					<div class="column-header-top">
						<span class="column-title">
							<span
								v-if="isBoard"
								class="column-dot"
								:style="
									stage.color ? { background: stage.color } : null
								"
								aria-hidden="true" />
							{{ stage.name }}
						</span>
						<span
							class="column-count"
							:class="{ 'column-count--full': isStageFull(stage) }"
							data-testid="column-count"
							>{{ stageCountLabel(stage) }}</span
						>
					</div>
					<div v-if="hasTotals" class="column-value-wrapper">
						<button
							type="button"
							class="column-value column-value--clickable"
							:aria-label="
								t(
									'pipelinq',
									'{total}, show product breakdown for {stage}',
									{
										total: stageTotalText(stage.name),
										stage: stage.name,
									},
								)
							"
							:aria-expanded="
								String(expandedBreakdownStage === stage.name)
							"
							@click.stop="toggleStageBreakdown(stage.name)">
							{{ stageTotalText(stage.name) }}
						</button>
						<span
							v-if="
								isBoard
								&& stage.probability !== undefined
								&& stage.probability !== null
							"
							class="column-probability"
							>· {{ stage.probability }}%</span
						>
						<div
							v-if="expandedBreakdownStage === stage.name"
							class="stage-breakdown"
							role="dialog"
							:aria-label="
								t('pipelinq', 'Product breakdown for {stage}', {
									stage: stage.name,
								})
							"
							@click.stop>
							<div class="stage-breakdown__header">
								<span class="stage-breakdown__title">
									{{
										t('pipelinq', 'Top products in {stage}', {
											stage: stage.name,
										})
									}}
								</span>
								<button
									type="button"
									class="stage-breakdown__close"
									:aria-label="t('pipelinq', 'Close')"
									@click.stop="expandedBreakdownStage = null">
									&times;
								</button>
							</div>
							<div
								v-if="
									getStageBreakdown(stage.name).items.length === 0
								"
								class="stage-breakdown__empty">
								{{
									t(
										'pipelinq',
										'No product breakdown available for this stage',
									)
								}}
							</div>
							<ul v-else class="stage-breakdown__list">
								<li
									v-for="entry in getStageBreakdown(stage.name)
										.items"
									:key="entry.product"
									class="stage-breakdown__row">
									<span class="stage-breakdown__name">{{
										entry.name
									}}</span>
									<span class="stage-breakdown__count"
										>{{ entry.count }}&times;</span
									>
									<span class="stage-breakdown__total">
										{{ selectedPipeline.totalsLabel || '' }}
										{{ entry.total.toLocaleString() }}
									</span>
								</li>
								<li
									v-if="
										getStageBreakdown(stage.name).remaining > 0
									"
									class="stage-breakdown__more">
									{{
										t('pipelinq', 'and {count} more', {
											count: getStageBreakdown(stage.name)
												.remaining,
										})
									}}
								</li>
							</ul>
						</div>
					</div>
				</div>
				<!-- A column's order is computed (stage order or score), so a card
				     can move between columns but not within one. The list is never
				     written back: the drop moves the card by changing its stage. -->
				<Draggable
					:modelValue="getStageItems(stage.name)"
					v-bind="dragOptions"
					:move="onCardMove"
					class="kanban-column__body"
					:class="dropListClass(stage.name)"
					v-on="stageListListeners(stage)">
					<template #item="{ element: item }">
						<PipelineCard
							v-bind="cardBindings(item)"
							:boardLook="isBoard"
							@open="openItem"
							@refresh="refreshItems" />
					</template>
				</Draggable>
			</div>

			<!-- Collapsed closed stages -->
			<div v-if="closedStages.length > 0" class="kanban-closed">
				<div
					v-for="stage in closedStages"
					:key="stage.name"
					class="kanban-closed-column"
					:class="{ expanded: expandedClosed === stage.name }"
					role="button"
					tabindex="0"
					:aria-expanded="expandedClosed === stage.name"
					:aria-label="
						t('pipelinq', 'Toggle closed stage {name}', {
							name: stage.name,
						})
					"
					@click="toggleClosedStage(stage.name)"
					@keydown.enter.prevent="toggleClosedStage(stage.name)"
					@keydown.space.prevent="toggleClosedStage(stage.name)">
					<span class="closed-title">{{ stage.name.toUpperCase() }}</span>
					<span class="closed-count">{{
						getStageItems(stage.name).length
					}}</span>
					<Draggable
						v-if="expandedClosed === stage.name"
						:modelValue="getStageItems(stage.name)"
						v-bind="dragOptions"
						:move="onCardMove"
						class="closed-items"
						:class="dropListClass(stage.name)"
						@click.stop
						v-on="stageListListeners(stage)">
						<template #item="{ element: item }">
							<PipelineCard
								v-bind="cardBindings(item)"
								@open="openItem"
								@refresh="refreshItems" />
						</template>
					</Draggable>
					<!-- Collapsed, the whole column is the drop target. The list is
					     empty, so a click still reaches the column and toggles it. -->
					<Draggable
						v-else
						:modelValue="[]"
						v-bind="dragOptions"
						class="closed-drop-zone"
						:class="dropListClass(stage.name)"
						@change="onCardDropped($event, stage)">
						<template #item>
							<span />
						</template>
					</Draggable>
				</div>
			</div>
		</div>

		<!-- List view -->
		<div v-else class="pipeline-board__list">
			<table class="list-table">
				<thead>
					<tr>
						<th
							v-for="column in listColumns"
							:key="column.key"
							scope="col"
							class="sortable"
							:aria-sort="ariaSortOf(column.key)">
							<button
								type="button"
								class="sort-button"
								@click="toggleSort(column.key)">
								{{ column.label }}
								<span
									v-if="sortBy === column.key"
									class="sort-indicator"
									aria-hidden="true"
									>{{ sortDir === 'asc' ? '▲' : '▼' }}</span
								>
							</button>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="item in sortedListItems"
						:key="item.id"
						class="list-row"
						:class="{ 'list-row--overdue': isItemOverdue(item) }"
						@click="openItem(item, $event)"
						@auxclick="openItem(item, $event)">
						<td class="list-title">
							{{ item.title }}
							<span v-if="isItemStale(item)" class="stale-badge">
								{{ t('pipelinq', 'Stale') }}
							</span>
						</td>
						<td>
							<span
								class="entity-badge"
								:class="'badge--' + item._schemaSlug">
								{{ item._schemaSlug.toUpperCase().slice(0, 4) }}
							</span>
						</td>
						<td>{{ getItemColumnValue(item) }}</td>
						<td>{{ item.assignee || '—' }}</td>
						<td>
							<span v-if="getItemTotalsValue(item) !== null">
								{{ selectedPipeline.totalsLabel || '' }}
								{{
									Number(getItemTotalsValue(item)).toLocaleString()
								}}
							</span>
							<span v-else>&#x2014;</span>
						</td>
						<td :class="{ 'overdue-date': isItemOverdue(item) }">
							{{
								formatDate(item.expectedCloseDate || item.occurredAt)
							}}
						</td>
						<td>
							<span
								v-if="item.priority"
								:style="{ color: getPriorityColor(item.priority) }">
								{{ getPriorityLabel(item.priority) }}
							</span>
						</td>
						<td>
							<LeadScoreBadge
								v-if="item._schemaSlug === 'lead'"
								:lead="item"
								compact />
						</td>
						<td>
							<span
								class="aging-badge"
								:class="getItemAgingClass(item)">
								{{ getItemAgeLabel(item) }}
							</span>
						</td>
					</tr>
				</tbody>
			</table>
			<p v-if="sortedListItems.length === 0" class="list-empty">
				{{ t('pipelinq', 'No items in this pipeline') }}
			</p>
		</div>

		<PipelineFormDialog
			v-if="showPipelineForm && selectedPipeline"
			:pipeline="selectedPipeline"
			@save="onPipelineSave"
			@cancel="showPipelineForm = false" />
	</div>
</template>

<script>
import {
	CnActionsBar,
	CnBuildiqEditButton,
	CnPageHeader,
	CnQuickFilterBar,
	openRowTarget,
	useLook,
} from '@conduction/nextcloud-vue'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActionCaption,
	NcActionCheckbox,
	NcActions,
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import Draggable from 'vuedraggable'
import Cog from 'vue-material-design-icons/Cog.vue'
import Download from 'vue-material-design-icons/Download.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Tune from 'vue-material-design-icons/Tune.vue'
import ViewColumn from 'vue-material-design-icons/ViewColumn.vue'
import LeadScoreBadge from '../../components/leadScore/LeadScoreBadge.vue'
import LeadCreateDialog from '../../dialogs/LeadCreateDialog.vue'
import PipelineFormDialog from '../../dialogs/PipelineFormDialog.vue'
import PipelineCard from './PipelineCard.vue'
import { downloadCsv } from '../../services/csvExport.js'
import { compareCallFirst } from '../../services/leadScore.js'
import { formatDate } from '../../services/localeUtils.js'
import { findLinkedPipeline } from '../../services/pipelineDeepLink.js'
import { choosePipeline, findOrphanedLeads } from '../../services/pipelineOrphans.js'
import { stageLimit } from '../../services/pipelinePayload.js'
import {
	formatAge,
	getAgingClass,
	getDaysInStage,
	isStale,
	pipelineEntitySlugs,
	pipelineOptionLabel,
	resolveObjectType,
} from '../../services/pipelineUtils.js'
import { jsonRequestHeaders } from '../../services/requestHeaders.js'
import { getPriorityColor, getPriorityLabel } from '../../services/requestStatus.js'
import { useObjectStore } from '../../store/modules/object.js'
import { initializeStores } from '../../store/store.js'
import {
	boardLeadIds,
	groupLeadProducts,
	productNames,
	productTotals,
} from './leadProductBreakdown.js'
import { placeOnStage, stagePayload, validationMessage } from './stageMove.js'

// What an unscoped pipeline (no propertyMappings, no legacy entityType) boards.
const UNSCOPED_SLUGS = ['lead', 'request']

// Shared by every column so a card can go from any column to any other. On
// touch a short hold starts the drag, so a swipe still scrolls the board.
// Sorting stays on: with `sort: false` Sortable does not let a card back into
// the column it came from. Reordering within a column is refused in
// `onCardMove` instead.
const DRAG_OPTIONS = {
	itemKey: 'id',
	group: 'pipeline-cards',
	animation: 150,
	delay: 150,
	delayOnTouchOnly: true,
	ghostClass: 'pipeline-card--ghost',
	chosenClass: 'pipeline-card--chosen',
}

export default {
	name: 'PipelineBoard',
	components: {
		CnActionsBar,
		CnBuildiqEditButton,
		Download,
		Magnify,
		NcActionButton,
		NcActionCaption,
		NcActionCheckbox,
		NcActions,
		Tune,
		LeadCreateDialog,
		Plus,
		CnPageHeader,
		CnQuickFilterBar,
		Draggable,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
		LeadScoreBadge,
		PipelineCard,
		PipelineFormDialog,
		ViewColumn,
		FormatListBulleted,
		Cog,
	},

	setup() {
		const { isBoard, lookClass } = useLook()
		return { isBoard, lookClass }
	},

	data() {
		return {
			selectedPipelineId: null,
			showPipelineForm: false,
			// Every lead, whatever its pipeline: for the opening choice and
			// for the leads no board shows.
			allLeads: [],
			showOrphans: false,
			itemsFetchSeq: 0,
			showFilter: 'all',
			/**
			 * @spec openspec/changes/archive/2026-05-31-2026-03-20-pipeline/tasks.md#task-1.1
			 */
			searchQuery: '',
			/** Index of the active chip above the board (0 is every open lead). */
			chipIndex: 0,
			/** Whether the New lead dialog is open. */
			showLeadCreate: false,
			expandedClosed: null,
			// The stage a card is being dragged out of, while a drag is on, and
			// whether it has been over another column since.
			dragSourceStage: null,
			dragLeftSource: false,
			loading: false,
			items: [],
			viewMode: 'kanban',
			sortBy: 'title',
			sortDir: 'asc',
			/** Order the cards in each column by score, highest first. */
			scoreOrder: false,
			/**
			 * Live-updates handles for the or-collection-{register}-{schema}
			 * subscriptions of every object type mapped into the selected
			 * pipeline (nc-vue liveUpdatesPlugin, default-on since
			 * beta.212). Managed by syncLiveSubscriptions(). liveTypesKey
			 * marks the (possibly in-flight) subscribed scope so a
			 * concurrent same-scope call doesn't double-subscribe;
			 * liveEpoch invalidates in-flight resolutions after a release
			 * (pipeline switch / destroy). Events are refetch HINTS only:
			 * the board re-runs fetchPipelineItems() (debounced via
			 * liveRefetchTimer) rather than patching from any payload.
			 */
			liveHandles: [],
			liveTypesKey: '',
			liveEpoch: 0,
			liveRefetchTimer: null,
			/**
			 * Map of leadId → LeadProduct[] for the visible pipeline. Populated
			 * after fetchPipelineItems so stage breakdowns are aggregated client-side.
			 *
			 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.1
			 */
			leadProductsByLead: {},
			/**
			 * Map of productId → product name, populated alongside leadProductsByLead.
			 *
			 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.2
			 */
			productNamesById: {},
			/**
			 * Name of the stage whose product-breakdown popover is open, or null.
			 *
			 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.3
			 */
			expandedBreakdownStage: null,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-16
		 */
		objectStore() {
			return useObjectStore()
		},

		/**
		 * The vuedraggable options every board column shares.
		 *
		 * @return {object}
		 * @spec exclude static drag configuration — no business logic
		 */
		dragOptions() {
			return DRAG_OPTIONS
		},

		/**
		 * The quick-filter chips' props, the same above the board and above the list.
		 *
		 * @return {object} The tabs, their counts and the active chip.
		 * @spec exclude presentational binding helper — no business logic
		 */
		chipBarBindings() {
			return {
				tabs: this.chipTabs,
				counts: this.chipCounts,
				activeIndex: this.chipIndex,
			}
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-23
		 */
		pipelines() {
			return this.objectStore.collections.pipeline || []
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-22
		 */
		pipelineSelectOptions() {
			return this.pipelines.map((p) => ({
				value: p.id,
				label: pipelineOptionLabel(p),
			}))
		},

		/**
		 * The leads no board column shows, with the reason.
		 *
		 * @return {Array<{lead: object, reason: string}>}
		 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-names-leads-that-are-on-no-board-req-raf-020
		 */
		orphanedLeads() {
			return findOrphanedLeads(this.allLeads, this.pipelines)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-25
		 */
		selectedPipeline() {
			if (!this.selectedPipelineId) return null
			return (
				this.pipelines.find((p) => p.id === this.selectedPipelineId) || null
			)
		},

		/**
		 * The registered object types the selected pipeline renders, used
		 * to scope the live collection subscriptions. Logical mapping
		 * slugs (request/complaint/contactmoment) resolve onto their
		 * registered supertype via resolveObjectType, mirroring
		 * fetchSchemaItems. Reactive on both the selected pipeline and
		 * the (async) type registration in initializeStores().
		 *
		 * @return {Array<string>} Sorted unique registered type slugs
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		liveTypes() {
			const pipeline = this.selectedPipeline
			if (!pipeline) return []
			const slugs = pipelineEntitySlugs(pipeline) ?? UNSCOPED_SLUGS
			const types = new Set()
			for (const slug of slugs) {
				const { objectType } = resolveObjectType(slug)
				if (this.objectStore.objectTypeRegistry[objectType]) {
					types.add(objectType)
				}
			}
			return [...types].sort()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-24
		 */
		propertyMappings() {
			return this.selectedPipeline?.propertyMappings || []
		},

		hasMultipleSchemas() {
			return this.propertyMappings.length > 1
		},

		hasTotals() {
			return this.propertyMappings.some((m) => m.totalsProperty)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-27
		 */
		showFilterOptions() {
			const options = [{ id: 'all', label: t('pipelinq', 'All') }]
			for (const mapping of this.propertyMappings) {
				options.push({
					id: mapping.schemaSlug,
					label:
						mapping.schemaSlug.charAt(0).toUpperCase()
						+ mapping.schemaSlug.slice(1)
						+ 's',
				})
			}
			return options
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-29
		 */
		sortedStages() {
			if (!this.selectedPipeline?.stages) return []
			return [...this.selectedPipeline.stages].sort(
				(a, b) => a.order - b.order,
			)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-21
		 */
		openStages() {
			return this.sortedStages.filter((s) => !s.isClosed)
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-3
		 */
		closedStages() {
			return this.sortedStages.filter((s) => s.isClosed)
		},

		/**
		 * Schema-filtered merged array of all pipeline items; no search applied.
		 *
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-1
		 */
		allItems() {
			let result = this.items
			const filter = this.showFilter?.id || this.showFilter || 'all'
			if (filter !== 'all') {
				result = result.filter((i) => i._schemaSlug === filter)
			}
			return result
		},

		/**
		 * allItems filtered by searchQuery (case-insensitive title match).
		 * Empty searchQuery passes all items through unchanged.
		 *
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-pipeline/tasks.md#task-1.2
		 */
		filteredItems() {
			const chipped = this.allItems.filter((item) =>
				this.matchesChip(item, this.chipIndex),
			)
			if (!this.searchQuery.trim()) return chipped
			const query = this.searchQuery.trim().toLowerCase()
			return chipped.filter((i) =>
				(i.title || '').toLowerCase().includes(query),
			)
		},

		/**
		 * The chips above the board, as the PqPipeline board draws them: every
		 * open lead, my leads, leads closing this month and stale leads.
		 *
		 * @return {Array<{label: string}>}
		 * @spec openspec/specs/pipeline/spec.md#requirement-pipeline-filtering-and-search-mvp-req-pipe-022
		 */
		chipTabs() {
			return [
				{ label: this.t('pipelinq', 'Sales pipeline') },
				{ label: this.t('pipelinq', 'My leads') },
				{ label: this.t('pipelinq', 'Closing this month') },
				{ label: this.t('pipelinq', 'Stale leads') },
			]
		},

		/**
		 * The number on each chip, counted over the leads the pipeline holds.
		 *
		 * @return {number[]}
		 * @spec openspec/specs/pipeline/spec.md#requirement-pipeline-filtering-and-search-mvp-req-pipe-022
		 */
		chipCounts() {
			return this.chipTabs.map(
				(_, index) =>
					this.allItems.filter((item) => this.matchesChip(item, index))
						.length,
			)
		},

		/**
		 * Board look: what narrows the board, as the toolbar's active chips:
		 * the pipeline, the type, the chip above the board and the search.
		 *
		 * @return {Array<{key: string, label: string}>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		activeFilterChips() {
			const chips = []
			if (this.selectedPipeline) {
				chips.push({
					key: 'pipeline',
					label: this.t('pipelinq', 'Pipeline: {name}', {
						name: this.selectedPipeline.title,
					}),
				})
			}
			const type = this.showFilter?.id || this.showFilter || 'all'
			if (type !== 'all') {
				const option = this.showFilterOptions.find((o) => o.id === type)
				chips.push({
					key: 'type',
					label: this.t('pipelinq', 'Type: {name}', {
						name: option ? option.label : type,
					}),
				})
			}
			if (this.chipIndex > 0 && this.chipTabs[this.chipIndex]) {
				chips.push({
					key: 'chip',
					label: this.chipTabs[this.chipIndex].label,
				})
			}
			if (this.searchQuery.trim()) {
				chips.push({
					key: 'search',
					label: this.t('pipelinq', 'Search: {text}', {
						text: this.searchQuery.trim(),
					}),
				})
			}
			return chips
		},

		/**
		 * The Filter button's accessible name, with the count while filters are active.
		 *
		 * @return {string}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		filterMenuLabel() {
			const count = this.activeFilterChips.length
			return count > 0
				? this.n('pipelinq', 'Filter, %n active', 'Filter, %n active', count)
				: this.t('pipelinq', 'Filter')
		},

		/**
		 * Board look: the view switch's cards segment opens the leads list.
		 *
		 * @return {{[mode: string]: {href: string, to: object}}}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		viewModeLinks() {
			const to = { name: 'Leads' }
			const href = this.$router ? this.$router.resolve(to).href : ''
			return href ? { cards: { href, to } } : {}
		},

		/**
		 * The line under the title: how many leads show, out of how many.
		 *
		 * @return {string}
		 * @spec openspec/specs/pipeline/spec.md#requirement-pipeline-filtering-and-search-mvp-req-pipe-022
		 */
		headerCountLine() {
			return this.t(
				'pipelinq',
				'{shown} of {total} open leads · board per stage',
				{
					shown: this.filteredItems.length,
					total: this.allItems.length,
				},
			)
		},

		/**
		 * The list view's sortable columns, in order.
		 *
		 * @return {Array<{key: string, label: string}>}
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-33
		 */
		listColumns() {
			return [
				{ key: 'title', label: this.t('pipelinq', 'Title') },
				{ key: 'schemaSlug', label: this.t('pipelinq', 'Type') },
				{ key: 'stage', label: this.t('pipelinq', 'Stage') },
				{ key: 'assignee', label: this.t('pipelinq', 'Assignee') },
				{ key: 'value', label: this.t('pipelinq', 'Value') },
				{ key: 'dueDate', label: this.t('pipelinq', 'Due Date') },
				{ key: 'priority', label: this.t('pipelinq', 'Priority') },
				{ key: 'score', label: this.t('pipelinq', 'Score') },
				{ key: 'age', label: this.t('pipelinq', 'Age') },
			]
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-28
		 * @spec openspec/specs/lead-management/spec.md#requirement-the-board-card-shows-the-score-req-lscore-002
		 */
		sortedListItems() {
			const items = [...this.filteredItems]
			const dir = this.sortDir === 'asc' ? 1 : -1
			if (this.sortBy === 'score') {
				// Highest first on the first click; no score always last.
				return items.sort((a, b) => dir * compareCallFirst(a, b))
			}
			const keyOf = this.listSortKey(this.sortBy)
			if (!keyOf) {
				return items
			}
			return items.sort((a, b) => {
				const valA = keyOf(a)
				const valB = keyOf(b)
				if (valA < valB) return -dir
				if (valA > valB) return dir
				return 0
			})
		},
	},

	watch: {
		/**
		 * Re-scope the live collection subscriptions when the selected
		 * pipeline (or the async type registration) changes.
		 *
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		liveTypes() {
			this.syncLiveSubscriptions()
		},

		/**
		 * Live event hint received on the store (or-collection event →
		 * liveUpdatesPlugin) — refresh the board through the existing
		 * fetch path, debounced, never patched from a payload.
		 *
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		'objectStore.liveLastEventAt': function () {
			this.onLiveEvent()
		},

		/**
		 * A link to `/pipeline?pipeline=` followed while the board is open.
		 *
		 * @spec openspec/specs/pipeline/spec.md#requirement-a-link-opens-the-board-on-the-pipeline-it-names-req-pdl-001
		 */
		'$route.query.pipeline': async function () {
			const id = this.linkedPipelineId()
			if (id) await this.selectPipeline(id)
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-15
	 */
	async mounted() {
		this.loading = true

		// Ensure object types are registered (by slug) before fetching. Shared,
		// memoised bootstrap — registers every type the app uses.
		await initializeStores()

		await this.objectStore.fetchCollection('pipeline', { _limit: 100 })

		if (this.pipelines.length > 0) {
			// Open where the open leads are: the default pipeline when it has
			// any, else the pipeline with the most (see choosePipeline).
			this.allLeads = await this.fetchAllLeads()
			// The select is live while the leads load: a pipeline chosen in the
			// meantime stays chosen (found live: the opening choice overwrote it).
			if (!this.selectedPipelineId) {
				this.selectedPipelineId =
					this.linkedPipelineId()
					|| choosePipeline(this.pipelines, this.allLeads)
				await this.fetchPipelineItems()
			}
		}
		this.loading = false
		this.syncLiveSubscriptions()
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-2
	 */
	beforeUnmount() {
		clearTimeout(this.liveRefetchTimer)
		this.releaseLiveSubscriptions()
	},

	methods: {
		/**
		 * The value a list column sorts on, or null for a column that does not sort.
		 *
		 * @param {string} sortBy The list column key.
		 * @return {((item: object) => (string|number))|null} Item to sort value.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-28
		 */
		listSortKey(sortBy) {
			const lower = (value) => (value || '').toLowerCase()
			const priorityOrder = { urgent: 0, high: 1, normal: 2, low: 3 }
			const keys = {
				title: (item) => lower(item.title),
				schemaSlug: (item) => item._schemaSlug,
				stage: (item) => lower(this.getItemColumnValue(item)),
				assignee: (item) => lower(item.assignee),
				value: (item) => Number(item.value) || 0,
				dueDate: (item) => item.expectedCloseDate || item.occurredAt || '',
				priority: (item) => priorityOrder[item.priority] ?? 2,
				age: (item) => getDaysInStage(item),
			}
			return keys[sortBy] || null
		},

		getPriorityLabel,
		getPriorityColor,

		/**
		 * Subscribe to live updates for every object type the selected
		 * pipeline renders (or-collection-{register}-{schema} via
		 * notify_push, visibility-gated polling fallback). Idempotent per
		 * scope; releases the previous subscriptions when the pipeline
		 * changes. Guarded with a pending-scope marker (liveTypesKey set
		 * before the awaits) plus an epoch counter so a release during an
		 * in-flight subscribe drops the stale handles instead of leaking
		 * them.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		async syncLiveSubscriptions() {
			if (typeof this.objectStore.subscribe !== 'function') {
				return
			}
			const types = this.liveTypes
			if (!this.claimLiveScope(types)) {
				return
			}
			const epoch = this.liveEpoch
			const handles = await this.subscribeLiveTypes(types)
			this.adoptLiveHandles(handles, epoch)
		},

		/**
		 * Take the scope of the given types: release the previous scope and
		 * mark this one pending before the subscribe awaits.
		 *
		 * @param {Array<string>} types The object types.
		 * @return {boolean} Whether there is a new, non-empty scope to subscribe.
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		claimLiveScope(types) {
			const key = types.join(',')
			if (key === this.liveTypesKey) {
				// Same scope already subscribed (or subscribe in flight).
				return false
			}
			this.releaseLiveSubscriptions()
			if (types.length === 0) {
				return false
			}
			this.liveTypesKey = key
			return true
		},

		/**
		 * Subscribe to each object type in turn. A failure stops the run and
		 * is logged; the handles gathered before it are kept.
		 *
		 * @param {Array<string>} types The object types.
		 * @return {Promise<Array>} The subscription handles.
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		async subscribeLiveTypes(types) {
			const handles = []
			try {
				for (const objectType of types) {
					handles.push(await this.objectStore.subscribe(objectType))
				}
			} catch (e) {
				console.warn(
					'[PipelineBoard] live subscription failed:',
					e?.message ?? e,
				)
			}
			return handles
		},

		/**
		 * Keep the new handles, unless the subscriptions were released while
		 * they were being made.
		 *
		 * @param {Array} handles The subscription handles.
		 * @param {number} epoch The live epoch the subscribe started in.
		 * @return {void}
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		adoptLiveHandles(handles, epoch) {
			if (this.liveEpoch !== epoch) {
				// Released while awaiting (pipeline switch / destroy) — drop
				// the now-stale subscriptions instead of leaking them.
				handles.forEach((h) => this.objectStore.unsubscribe(h))
				return
			}
			this.liveHandles = handles
			if (handles.length === 0) {
				this.liveTypesKey = ''
			}
		},

		/**
		 * Release the current live subscriptions, if any, and invalidate
		 * any in-flight subscribe (its resolution unsubscribes itself via
		 * the epoch check).
		 *
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		releaseLiveSubscriptions() {
			this.liveEpoch += 1
			this.liveTypesKey = ''
			if (typeof this.objectStore.unsubscribe === 'function') {
				this.liveHandles.forEach((h) => this.objectStore.unsubscribe(h))
			}
			this.liveHandles = []
		},

		/**
		 * Debounced refetch on a live event hint. The board keeps its own
		 * filtered item set (pipeline + ticketType filters), so re-run the
		 * existing fetchPipelineItems() path instead of reading the
		 * store's generic collection refetch. Skipped while a fetch is
		 * already in flight.
		 *
		 * @spec openspec/specs/realtime-updates-ui/spec.md
		 */
		onLiveEvent() {
			if (this.liveHandles.length === 0) {
				return
			}
			clearTimeout(this.liveRefetchTimer)
			this.liveRefetchTimer = setTimeout(() => {
				if (this.loading) {
					return
				}
				this.refreshItems()
			}, 500)
		},

		/**
		 * @param {object} pipelineData The edited pipeline payload to save
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-19
		 */
		async onPipelineSave(pipelineData) {
			await this.objectStore.saveObject('pipeline', pipelineData)
			this.showPipelineForm = false
			await this.objectStore.fetchCollection('pipeline', { _limit: 100 })
			await this.refreshItems()
		},

		getMappingForItem(item) {
			return (
				this.propertyMappings.find((m) => m.schemaSlug === item._schemaSlug)
				|| null
			)
		},

		/**
		 * @param {object} item The board item
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-10
		 */
		getColumnProperty(item) {
			const mapping = this.getMappingForItem(item)
			return mapping?.columnProperty || 'stage'
		},

		getItemColumnValue(item) {
			return item[this.getColumnProperty(item)] || ''
		},

		/**
		 * @param {object} item The board item
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-11
		 */
		getItemTotalsValue(item) {
			const mapping = this.getMappingForItem(item)
			if (!mapping?.totalsProperty) return null
			const val = item[mapping.totalsProperty]
			return val !== undefined && val !== null ? val : null
		},

		/**
		 * Returns items in the given stage, filtered by searchQuery via filteredItems.
		 * Empty columns remain visible even when search is active.
		 *
		 * With "Highest score first" on, the cards are ordered by score.
		 *
		 * @param {string} stageName The stage (column) name
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-12
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-pipeline/tasks.md#task-1.2
		 * @spec openspec/specs/lead-management/spec.md#requirement-the-board-card-shows-the-score-req-lscore-002
		 */
		getStageItems(stageName) {
			return this.filteredItems
				.filter((item) => {
					const colValue = this.getItemColumnValue(item)
					if (colValue === stageName) return true
					if (
						!colValue
						&& this.openStages.length > 0
						&& this.openStages[0].name === stageName
					)
						return true
					return false
				})
				.sort((a, b) =>
					this.scoreOrder
						? compareCallFirst(a, b)
						: (a.stageOrder || 0) - (b.stageOrder || 0),
				)
		},

		/**
		 * The stage total as the column header shows it, "EUR 350" or "350"
		 * without a totals label. The total button's accessible name starts
		 * with this same text, so a speech-input user can say what they see
		 * (WCAG 2.5.3 Label in name, issue #4427).
		 *
		 * @param {string} stageName The stage (column) name
		 * @return {string}
		 * @spec openspec/specs/accessibility-conformance/spec.md#requirement-the-back-office-is-checked-for-wcag-21-aa-on-every-nightly-run-req-pas-001
		 */
		stageTotalText(stageName) {
			const amount = this.getStageTotalValue(stageName).toLocaleString()
			const label = this.selectedPipeline?.totalsLabel || ''
			return label ? `${label} ${amount}` : amount
		},

		/**
		 * @param {string} stageName The stage (column) name
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-13
		 */
		getStageTotalValue(stageName) {
			const stageItems = this.getStageItems(stageName)
			let total = 0
			for (const item of stageItems) {
				const mapping = this.getMappingForItem(item)
				if (mapping?.totalsProperty && item[mapping.totalsProperty]) {
					total += Number(item[mapping.totalsProperty])
				}
			}
			return total
		},

		/**
		 * The pipeline the address names with `?pipeline=<id or slug>`.
		 *
		 * @return {string|null} Its id, or null when none or no match.
		 * @spec openspec/specs/pipeline/spec.md#requirement-a-link-opens-the-board-on-the-pipeline-it-names-req-pdl-001
		 */
		linkedPipelineId() {
			return findLinkedPipeline(this.pipelines, this.$route?.query?.pipeline)
		},

		/**
		 * Fetches items for the selected pipeline and resets the search query.
		 *
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-18
		 * @spec openspec/changes/archive/2026-05-31-2026-03-20-pipeline/tasks.md#task-1.1
		 */
		/**
		 * The board look's pipeline select chose a pipeline.
		 *
		 * @param {string} id The pipeline's id.
		 * @return {Promise<void>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async selectPipeline(id) {
			if (!id || id === this.selectedPipelineId) return
			this.selectedPipelineId = id
			await this.onPipelineChange()
		},

		/**
		 * An active chip's remove button: the pipeline goes back to the one
		 * the board opens with, the others back to their default.
		 *
		 * @param {{key: string}} chip The chip.
		 * @return {Promise<void>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async removeActiveFilter(chip) {
			if (chip.key === 'pipeline') {
				await this.selectPipeline(
					choosePipeline(this.pipelines, this.allLeads),
				)
			} else if (chip.key === 'type') {
				this.showFilter = 'all'
			} else if (chip.key === 'chip') {
				this.chipIndex = 0
			} else if (chip.key === 'search') {
				this.searchQuery = ''
			}
		},

		/**
		 * Clear all: every narrowing back to its default.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		async clearActiveFilters() {
			this.showFilter = 'all'
			this.chipIndex = 0
			this.searchQuery = ''
			await this.selectPipeline(choosePipeline(this.pipelines, this.allLeads))
		},

		async onPipelineChange() {
			this.searchQuery = ''
			await this.fetchPipelineItems()
		},

		/**
		 * @param {object} [options] Fetch options.
		 * @param {boolean} [options.silent] Refresh in place, without the loading state.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-7
		 */
		async fetchPipelineItems({ silent = false } = {}) {
			if (!this.selectedPipelineId) return
			// Only the latest fetch may write, so a silent refresh that lands
			// after a pipeline switch cannot put the old pipeline's items back.
			const seq = ++this.itemsFetchSeq
			if (!silent) {
				this.loading = true
			}

			const items = await this.fetchSelectedPipelineItems()

			if (seq === this.itemsFetchSeq) {
				this.items = items
				await this.fetchLeadProductsForStages()
			}
			if (!silent && seq === this.itemsFetchSeq) {
				this.loading = false
			}
		},

		/**
		 * The items of the selected pipeline: through its property mappings
		 * when it has any, by entity slug otherwise.
		 *
		 * @return {Promise<Array<object>>} The board items.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-7
		 */
		fetchSelectedPipelineItems() {
			const pipeline = this.selectedPipeline
			return pipeline?.propertyMappings && pipeline.propertyMappings.length > 0
				? this.fetchItemsViaMappings(pipeline)
				: this.fetchItemsBySlug(pipeline)
		},

		/**
		 * Refresh the items already on the board without a loading state.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/lead-management/spec.md
		 */
		refreshItems() {
			return this.fetchPipelineItems({ silent: true })
		},

		/**
		 * Batch-fetch all LeadProduct objects for leads in the visible pipeline so
		 * the per-stage product-value breakdown can be computed client-side.
		 *
		 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.1
		 */
		async fetchLeadProductsForStages() {
			const leadIds = boardLeadIds(this.items)

			if (leadIds.size === 0) {
				this.clearLeadProducts()
				return
			}

			try {
				// Bulk fetch — filter client-side by leadId so we only emit one
				// network call per board load. Backend `findAll` parameter for
				// arrays is not contractually stable across OR versions.
				const lpCollection = await this.objectStore.fetchCollection(
					'leadProduct',
					{
						_limit: 500,
					},
				)
				const { byLead, productIds } = groupLeadProducts(
					lpCollection,
					leadIds,
				)
				this.leadProductsByLead = byLead
				this.productNamesById = await this.fetchProductNames(productIds)
			} catch {
				this.clearLeadProducts()
			}
		},

		/**
		 * The names of the given products, read from the store; none without products.
		 *
		 * @param {Set<string>} productIds The products to name.
		 * @return {Promise<object>} The names by product id.
		 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.1
		 */
		async fetchProductNames(productIds) {
			if (productIds.size === 0) {
				return {}
			}
			const products = await this.objectStore.fetchCollection('product', {
				_limit: 500,
			})
			return productNames(products, productIds)
		},

		/**
		 * Forget the line items and product names of the board leads.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.1
		 */
		clearLeadProducts() {
			this.leadProductsByLead = {}
			this.productNamesById = {}
		},

		/**
		 * Aggregates LeadProduct objects in the given stage by product UUID,
		 * returning the top 5 by aggregate value plus a "remaining" count.
		 *
		 * @param {string} stageName Stage to aggregate.
		 * @return {{items: Array<{product: string, name: string, count: number, total: number}>, remaining: number}} Top-5 entries plus remaining count.
		 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.2
		 */
		getStageBreakdown(stageName) {
			const stageLeads = this.getStageItems(stageName).filter(
				(i) => i._schemaSlug === 'lead',
			)
			const lineItems = stageLeads.flatMap(
				(lead) => this.leadProductsByLead[lead.id] || [],
			)
			const sorted = productTotals(lineItems, this.productNamesById)
			const top = sorted.slice(0, 5)
			const remaining = Math.max(0, sorted.length - top.length)
			return { items: top, remaining }
		},

		/**
		 * Toggles the breakdown popover for the given stage.
		 *
		 * @param {string} stageName Stage whose breakdown to show or hide.
		 * @spec openspec/changes/archive/2026-06-14-lead-product-link/tasks.md#task-4.3
		 */
		toggleStageBreakdown(stageName) {
			this.expandedBreakdownStage =
				this.expandedBreakdownStage === stageName ? null : stageName
		},

		/**
		 * @param {object} pipeline The pipeline whose propertyMappings drive the fetch
		 * @return {Promise<Array<object>>} The board items
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-6
		 */
		async fetchItemsViaMappings(pipeline) {
			const mappings = pipeline.propertyMappings || []
			const promises = mappings.map(async (mapping) => {
				const rawItems = await this.fetchSchemaItems(mapping.schemaSlug)
				return rawItems.map((item) => ({
					...item,
					_schemaSlug: mapping.schemaSlug,
					_entityType: mapping.schemaSlug,
				}))
			})
			const results = await Promise.all(promises)
			return results.flat()
		},

		/**
		 * Fetch items for a pipeline without property mappings: the legacy
		 * `entityType`, or every boardable type when it is unscoped.
		 *
		 * @param {object|null} pipeline The selected pipeline
		 * @return {Promise<Array<object>>} The board items
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-5
		 */
		async fetchItemsBySlug(pipeline) {
			const slugs = pipelineEntitySlugs(pipeline) ?? UNSCOPED_SLUGS
			const results = await Promise.all(
				slugs.map(async (slug) => {
					const rawItems = await this.fetchSchemaItems(slug)
					return rawItems.map((item) => ({
						...item,
						_schemaSlug: slug,
						_entityType: slug,
					}))
				}),
			)
			return results.flat()
		},

		/**
		 * Every lead, whatever its pipeline, for the opening choice and the
		 * leads no board shows. A failed read yields none, so the board still
		 * opens on the default pipeline.
		 *
		 * @return {Promise<Array<object>>} The leads.
		 * @spec openspec/specs/pipeline/spec.md#requirement-the-board-opens-where-the-open-leads-are-req-raf-021
		 */
		async fetchAllLeads() {
			const config = this.objectStore.objectTypeRegistry.lead
			if (!config) return []
			try {
				const url = generateUrl(
					`/apps/openregister/api/objects/${config.register}/${config.schema}?_limit=500`,
				)
				const response = await fetch(url, {
					headers: jsonRequestHeaders(),
				})
				if (!response.ok) return []
				const data = await response.json()
				return Array.isArray(data.results) ? data.results : []
			} catch {
				return []
			}
		},

		/**
		 * Fetch the pipeline's items for one logical schema slug.
		 *
		 * `schemaSlug` is a *logical* type — it comes from a pipeline's stored
		 * propertyMappings, so it can still read `request` / `complaint` /
		 * `contactmoment`. Those three now live in the `ticket` supertype, so the
		 * slug is resolved to its registered object type plus a `ticketType`
		 * filter (unify-ticket-supertype). Items keep the logical slug in
		 * `_schemaSlug` so mappings, badges, filters and routing still line up.
		 *
		 * @param {string} schemaSlug The logical schema slug from the pipeline's propertyMappings
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-8
		 */
		async fetchSchemaItems(schemaSlug) {
			const { objectType, ticketType } = resolveObjectType(schemaSlug)
			const config = this.objectStore.objectTypeRegistry[objectType]
			if (!config) return []

			try {
				const ticketFilter = ticketType ? `ticketType=${ticketType}&` : ''
				// A lead's win chance is a `materialise: false` calculation, served
				// only on `_extend[]=calculations` (lead-win-probability-recency).
				const extend = objectType === 'lead' ? '_extend[]=calculations&' : ''
				const url = generateUrl(
					`/apps/openregister/api/objects/${config.register}/${config.schema}?${ticketFilter}${extend}pipeline=${this.selectedPipelineId}&_limit=200`,
				)
				const response = await fetch(url, {
					headers: jsonRequestHeaders(),
				})
				if (!response.ok) return []
				const data = await response.json()
				return data.results || data || []
			} catch {
				return []
			}
		},

		/**
		 * A card was picked up in the given column.
		 *
		 * @param {string} stageName The column it came from.
		 * @spec exclude drag bookkeeping — no business logic
		 */
		onDragStart(stageName) {
			this.dragSourceStage = stageName
			this.dragLeftSource = false
		},

		/**
		 * The leads on the board, as the board shows them, as a CSV file.
		 *
		 * @return {void}
		 * @spec openspec/specs/pipeline/spec.md
		 */
		downloadLeads() {
			const rows = this.filteredItems.map((item) => ({
				title: item.title || '',
				stage: item.stage || '',
				value: item.value ?? '',
				probability: item.probability ?? '',
				assignee: item.assignee || '',
				expectedCloseDate: item.expectedCloseDate || '',
			}))
			downloadCsv('pipeline.csv', rows, [
				'title',
				'stage',
				'value',
				'probability',
				'assignee',
				'expectedCloseDate',
			])
		},

		/**
		 * The drag ended, dropped or cancelled.
		 *
		 * @spec exclude drag bookkeeping — no business logic
		 */
		onDragEnd() {
			this.dragSourceStage = null
			this.dragLeftSource = false
		},

		/**
		 * vuedraggable's `move` check, run before the placeholder moves. Into
		 * another column is always allowed. Within the card's own column only
		 * the way back in is: the column orders itself, so a reorder there has
		 * nothing to keep.
		 *
		 * @param {{from: HTMLElement, to: HTMLElement, dragged: HTMLElement}} evt The Sortable move event.
		 * @return {boolean} Whether the placeholder may move.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-17
		 */
		onCardMove(evt) {
			if (evt.to !== evt.from) {
				this.dragLeftSource = true
				return true
			}
			return evt.dragged.parentNode !== evt.to
		},

		/**
		 * Select a quick-filter chip; clearing the chips selects the first.
		 *
		 * @param {number|null} value The chip picked, or null when cleared.
		 * @spec exclude presentational binding helper — no business logic
		 */
		setChipIndex(value) {
			this.chipIndex = value === null ? 0 : value
		},

		/**
		 * The drag listeners of a column's card list, open or expanded closed.
		 *
		 * @param {object} stage The column's stage.
		 * @return {object} The start, end and change listeners.
		 * @spec exclude presentational binding helper — no business logic
		 */
		stageListListeners(stage) {
			return {
				start: () => this.onDragStart(stage.name),
				end: this.onDragEnd,
				change: (event) => this.onCardDropped(event, stage),
			}
		},

		/**
		 * The props every card on the board gets.
		 *
		 * @param {object} item The lead or request on the card.
		 * @return {object} The card's props.
		 * @spec exclude presentational binding helper — no business logic
		 */
		cardBindings(item) {
			return {
				item,
				entityType: item._schemaSlug,
				stages: this.sortedStages,
				columnProperty: this.getColumnProperty(item),
			}
		},

		/**
		 * Classes for a column's card list. The placeholder only shows while
		 * the card has not left its column, where it marks the card's own
		 * spot. Anywhere else it would promise a position the column's order
		 * does not keep, so the column is highlighted instead.
		 *
		 * @param {string} stageName The column's stage.
		 * @return {object} The class map.
		 * @spec exclude presentational drag-preview helper — no business logic
		 */
		dropListClass(stageName) {
			return {
				'kanban-drop--target':
					this.dragSourceStage !== stageName || this.dragLeftSource,
			}
		},

		/**
		 * A column's vuedraggable `change` event. Only `added` matters: the
		 * column a card left emits `removed`, and a drop back into the card's
		 * own column emits `moved`, which vuedraggable has already undone on
		 * screen.
		 *
		 * @param {{added?: {element: object}}} event The vuedraggable change event.
		 * @param {object} targetStage The stage of the column the card landed in.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-17
		 */
		onCardDropped(event, targetStage) {
			if (event.added) {
				this.moveItemToStage(event.added.element, targetStage)
			}
		},

		/**
		 * Move a card to another stage. The card moves on screen at once; the
		 * save sends the whole object, because a PUT with only the changed field
		 * fails OpenRegister's required-field validation. The object is re-read
		 * first, so a field changed since the board loaded is not written back
		 * with its old value. A failed save puts the card back.
		 *
		 * @param {object} item The board item that was dropped.
		 * @param {object} targetStage The stage it was dropped on.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-17
		 */
		async moveItemToStage(item, targetStage) {
			const columnProp = this.getColumnProperty(item)
			if (item[columnProp] === targetStage.name) return

			const previous = placeOnStage({ item, columnProp, targetStage })

			// A request/complaint/contactmoment is stored as a `ticket` and must
			// keep its ticketType discriminator (unify-ticket-supertype).
			const { objectType, ticketType } = resolveObjectType(item._schemaSlug)
			const current = await this.objectStore.fetchObject(objectType, item.id)
			const saved = current
				? await this.objectStore.saveObject(
						objectType,
						stagePayload(current, {
							item,
							columnProp,
							previous,
							ticketType,
						}),
					)
				: null
			if (!saved) {
				Object.assign(item, previous)
				showError(
					validationMessage(this.objectStore.errors?.[objectType])
						?? t('pipelinq', 'Could not move the card to {stage}.', {
							stage: targetStage.name,
						}),
				)
				return
			}
			await this.refreshItems()
		},

		/**
		 * The column header count: the number of items, against the limit when the stage has one.
		 *
		 * @param {object} stage The stage.
		 * @return {string} "3" or "3 / 8".
		 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-a-stage-can-carry-a-limit-req-psl-001
		 */
		stageCountLabel(stage) {
			const count = this.getStageItems(stage.name).length
			const max = stageLimit(stage)
			return max === null ? String(count) : `${count} / ${max}`
		},

		/**
		 * Whether a stage with a limit holds as many items as it may, or more.
		 *
		 * @param {object} stage The stage.
		 * @return {boolean} True when full.
		 * @spec openspec/changes/pipeline-stage-limit/specs/pipeline-stage-limits/spec.md#requirement-a-stage-can-carry-a-limit-req-psl-001
		 */
		isStageFull(stage) {
			const max = stageLimit(stage)
			return max !== null && this.getStageItems(stage.name).length >= max
		},

		/**
		 * @param {string} stageName The closed stage to expand or collapse
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-31
		 */
		toggleClosedStage(stageName) {
			this.expandedClosed =
				this.expandedClosed === stageName ? null : stageName
		},

		/**
		 * The list header's sort state for assistive technology.
		 *
		 * @param {string} column The list-view column key.
		 * @return {string} `ascending`, `descending` or `none`.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-33
		 */
		ariaSortOf(column) {
			if (this.sortBy !== column) {
				return 'none'
			}
			return this.sortDir === 'asc' ? 'ascending' : 'descending'
		},

		/**
		 * @param {string} column The list-view column key to sort by
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-33
		 */
		toggleSort(column) {
			if (this.sortBy === column) {
				this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc'
			} else {
				this.sortBy = column
				this.sortDir = 'asc'
			}
		},

		/**
		 * @param {object} item The board item
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-14
		 */
		isItemOverdue(item) {
			const dateStr = item.expectedCloseDate || item.occurredAt
			if (!dateStr) return false
			return new Date(dateStr) < new Date()
		},

		/**
		 * @param {string|null} dateStr The ISO date string to format
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-9
		 */
		formatDate(dateStr) {
			if (!dateStr) return '—'
			return formatDate(dateStr)
		},

		/**
		 * Whether a lead belongs under a chip. Chip 0 keeps every lead.
		 *
		 * @param {object} item The lead.
		 * @param {number} index The chip index.
		 * @return {boolean}
		 * @spec openspec/specs/pipeline/spec.md#requirement-pipeline-filtering-and-search-mvp-req-pipe-022
		 */
		matchesChip(item, index) {
			if (index === 1) {
				const uid = window.OC?.getCurrentUser?.()?.uid ?? ''
				return Boolean(uid) && item.assignee === uid
			}
			if (index === 2) {
				const close = item.expectedCloseDate
					? new Date(item.expectedCloseDate)
					: null
				const now = new Date()
				return (
					Boolean(close)
					&& close.getFullYear() === now.getFullYear()
					&& close.getMonth() === now.getMonth()
				)
			}
			if (index === 3) {
				return this.isItemStale(item)
			}
			return true
		},

		/**
		 * A lead was created from the header: close the dialog and reload the board.
		 *
		 * @return {Promise<void>}
		 */
		async onLeadCreated() {
			this.showLeadCreate = false
			this.allLeads = await this.fetchAllLeads()
			await this.fetchPipelineItems()
		},

		isItemStale(item) {
			return isStale(item, item._schemaSlug)
		},

		getItemAgingClass(item) {
			return getAgingClass(getDaysInStage(item))
		},

		getItemAgeLabel(item) {
			return formatAge(getDaysInStage(item))
		},

		/**
		 * @param {object} item The board item to open
		 * @param {MouseEvent|KeyboardEvent} [event] The triggering event; a modified or middle click opens a new tab.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-pipeline-ui/tasks.md#task-20
		 */
		openItem(item, event) {
			if (item._schemaSlug === 'lead') {
				openRowTarget(
					event,
					{ name: 'LeadDetail', params: { id: item.id } },
					this.$router,
				)
			} else if (item._schemaSlug === 'request') {
				// `_schemaSlug` keeps the LOGICAL slug ('request'), but the row is
				// stored as a `ticket` (unify-ticket-supertype) and opens on the
				// unified TicketDetail page.
				openRowTarget(
					event,
					{ name: 'TicketDetail', params: { id: item.id } },
					this.$router,
				)
			}
		},
	},
}
</script>

<style scoped>
.pipeline-board {
	padding: 20px 28px;
	height: 100%;
	display: flex;
	flex-direction: column;
}

.pipeline-board__chips {
	margin-bottom: 16px;
}

.pipeline-board__toolbar {
	margin-bottom: 20px;
	flex-shrink: 0;
}

.pipeline-board__toolbar .pipeline-board__chips {
	margin-bottom: 0;
}

.pipeline-board__toolbar .pipeline-board__search {
	flex: 1 1 260px;
	max-width: 360px;
}

.pipeline-board__settings-link {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	min-height: 0;
	margin: 0;
	padding: 0;
	border: 0;
	background: transparent;
	color: var(--color-primary-element);
	font-size: 14px;
	font-weight: 600;
	text-decoration: underline;
	cursor: pointer;
}

.pipeline-board__settings-link:disabled {
	color: var(--color-text-maxcontrast);
	cursor: default;
}

/* Row 3 under the pipeline and the search: the hint, then the active filters on the right. */
.pipeline-board__toolbar-break {
	flex: 0 0 100%;
	height: 0;
}

/* Board look (PqPipeline): the content starts 24px down and the header 4px
   under that, so the title sits at 96. The title and the 40px buttons share
   the first row, 10px apart; the count line takes the row 6px under it and
   the header ends 8px lower, 20px above the chips. The header's own text
   is CnPageHeader's markup, which this scoped block reaches only through
   :deep. */
.cn-look-board.pipeline-board {
	padding-top: 24px;
}

.cn-look-board.pipeline-board > .cn-page-header {
	display: grid;
	grid-template-columns: minmax(0, 1fr) repeat(3, auto);
	align-items: start;
	row-gap: 6px;
	column-gap: 10px;
	padding: 4px 0 8px;
	margin-bottom: 20px;
}

.cn-look-board.pipeline-board > .cn-page-header :deep(.cn-page-header__text) {
	display: contents;
}

.cn-look-board.pipeline-board > .cn-page-header :deep(.cn-page-header__title) {
	grid-column: 1;
	grid-row: 1;
}

.cn-look-board.pipeline-board > .cn-page-header :deep(.cn-page-header__description) {
	grid-column: 1 / -1;
	grid-row: 2;
	/* nextcloud-vue's standalone-header rule (look-board.css, a selector of
	   nine :not() classes) gives the description a 12.4px top margin, which
	   put the count line 18px under the title row instead of 6px. */
	margin: 0 !important;
}

.cn-look-board.pipeline-board > .cn-page-header > .button-vue {
	grid-row: 1;
	height: var(--cn-board-control-height, 40px) !important;
	min-height: var(--cn-board-control-height, 40px) !important;
	padding: 0 14px !important;
}

.cn-look-board.pipeline-board > .cn-page-header > .button-vue--primary {
	padding: 0 16px !important;
}

/* On a phone the header wraps: the title takes its own row, the buttons the
   rows under it and the count line the row after them. In the grid the three
   buttons left the title 0px of a 320px header, so "Pipeline" read "P"
   (WCAG 1.4.10 Reflow, #4426). */
@media (max-width: 512px) {
	.cn-look-board.pipeline-board > .cn-page-header {
		display: flex;
		flex-wrap: wrap;
	}

	.cn-look-board.pipeline-board > .cn-page-header :deep(.cn-page-header__title) {
		flex: 1 1 100%;
	}

	.cn-look-board.pipeline-board
		> .cn-page-header
		:deep(.cn-page-header__description) {
		flex: 1 1 100%;
		order: 1;
	}
}

/* The chips stand on the page, without the quick filter bar's band. */
.cn-look-board .pipeline-board__toolbar .pipeline-board__chips {
	padding: 0;
	background: transparent;
}

/* The settings link is a bare underlined link. Nextcloud gives every
   `button:not(.button-vue)` a margin and a ground, and a theme sets the
   ground with `!important`, so these are `!important` too. */
.cn-look-board .pipeline-board__toolbar button.pipeline-board__settings-link {
	--nldesign-component-button-background-color: transparent;
	min-height: 0;
	margin: 0 !important;
	border: 0 !important;
	border-radius: 0 !important;
	background: transparent !important;
}

.pipeline-board__header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 20px;
	flex-shrink: 0;
}

.pipeline-board__controls {
	display: flex;
	gap: 12px;
	align-items: center;
}

.pipeline-selector {
	min-width: 250px;
}

.show-filter {
	min-width: 140px;
}

.pipeline-search {
	min-width: 200px;
	max-width: 300px;
}

.view-toggle {
	display: flex;
	gap: 2px;
	margin-inline-start: 8px;
}

.pipeline-board__orphans {
	margin: 0 0 12px;
}

.pipeline-board__orphan-list {
	margin: 8px 0 0;
	padding-inline-start: 20px;
	list-style: disc;
}

.pipeline-board__orphan-reason {
	margin-inline-start: 8px;
	color: var(--color-text-maxcontrast);
}

.pipeline-board__empty {
	padding: 60px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.pipeline-board__columns {
	display: flex;
	gap: 12px;
	overflow-x: auto;
	flex: 1;
	align-items: flex-start;
	padding-bottom: 8px;
}

.kanban-column {
	min-width: 260px;
	max-width: 300px;
	flex-shrink: 0;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	display: flex;
	flex-direction: column;
	max-height: calc(100vh - 200px);
}

.kanban-column__header {
	position: relative;
	padding: 13px 12px 10px;
	border-radius: var(--border-radius-large) var(--border-radius-large) 0 0;
	border-bottom: 1px solid var(--color-border);
}

/* The stage edge is a straight bar that stops where the corner curve starts. */
.kanban-column__header::before {
	content: '';
	position: absolute;
	inset-block-start: 0;
	inset-inline: var(--border-radius-large);
	border-block-start: 3px solid var(--kanban-column-accent, var(--color-primary));
	pointer-events: none;
}

.column-header-top {
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.column-title {
	font-weight: 700;
	font-size: 13px;
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

.column-count.column-count--full {
	background: var(--color-warning);
	color: var(--color-warning-text, var(--color-main-text));
	font-weight: 700;
}

.column-count {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 20px;
	height: 20px;
	padding: 0 6px;
	border-radius: 10px;
	font-size: 11px;
	font-weight: 600;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

.column-value {
	display: block;
	font-size: 13px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	margin-top: 2px;
}

.column-value-wrapper {
	position: relative;
	margin-top: 2px;
}

.column-value--clickable {
	background: none;
	border: none;
	padding: 0;
	cursor: pointer;
	font: inherit;
	color: inherit;
	text-align: start;
	width: 100%;
}

.column-value--clickable:hover,
.column-value--clickable:focus-visible {
	color: var(--color-primary);
	outline: none;
	text-decoration: underline;
}

.stage-breakdown {
	position: absolute;
	top: calc(100% + 6px);
	inset-inline: 0;
	z-index: 20;
	min-width: 220px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	box-shadow: 0 6px 18px var(--color-box-shadow, rgba(0, 0, 0, 0.18));
	padding: 8px 10px;
}

.stage-breakdown__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding-bottom: 6px;
	border-bottom: 1px solid var(--color-border);
	margin-bottom: 6px;
}

.stage-breakdown__title {
	font-size: 12px;
	font-weight: 700;
	color: var(--color-text-maxcontrast);
}

.stage-breakdown__close {
	background: none;
	border: none;
	font-size: 16px;
	line-height: 1;
	cursor: pointer;
	padding: 0 4px;
	color: var(--color-text-maxcontrast);
}

.stage-breakdown__empty {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	padding: 4px 0;
}

.stage-breakdown__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.stage-breakdown__row {
	display: grid;
	grid-template-columns: 1fr auto auto;
	gap: 6px;
	align-items: baseline;
	font-size: 12px;
	padding: 3px 0;
}

.stage-breakdown__name {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.stage-breakdown__count {
	color: var(--color-text-maxcontrast);
}

.stage-breakdown__total {
	font-weight: 600;
}

.stage-breakdown__more {
	margin-top: 4px;
	font-size: 11px;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.kanban-column__body {
	padding: 4px;
	display: flex;
	flex-direction: column;
	gap: 1px;
	overflow-y: auto;
	flex: 1;
	/* An empty column still needs room to drop a card into. */
	min-height: 80px;
}

/* Board look (PqPipeline): 240px columns on the grey ground, 16px apart, no
   border, the stage's dot before its name, the cards 12px apart. */
.cn-look-board .pipeline-board__columns {
	gap: 16px;
}

.cn-look-board .kanban-column {
	width: 240px;
	min-width: 240px;
	max-width: 240px;
	gap: 12px;
	padding: 12px;
	border: 0;
	border-radius: 12px;
	background: var(--color-background-dark);
}

.cn-look-board .kanban-column__header::before {
	content: none;
}

.cn-look-board .kanban-column__header {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 0;
	border: 0;
	border-radius: 0;
	line-height: normal;
}

.cn-look-board .column-title {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	font-size: 15px;
	letter-spacing: 0;
	text-transform: none;
}

.cn-look-board .column-dot {
	width: 10px;
	height: 10px;
	flex: none;
	border-radius: 50%;
	background: var(--color-primary-element);
}

.cn-look-board .column-count {
	min-width: 0;
	height: auto;
	padding: 1px 8px;
	background: var(--color-main-background);
	color: var(--cn-board-text-soft, var(--color-main-text));
	font-size: 12px;
	font-weight: 700;
}

.cn-look-board .column-value-wrapper {
	display: flex;
	align-items: baseline;
	gap: 4px;
	margin-top: 0;
	padding-inline-start: 18px;
	font-size: 13px;
}

.cn-look-board .column-value {
	width: auto;
	margin-top: 0;
	color: var(--color-main-text);
	font-weight: 700;
}

/* The total is a button: the server's button rule gives it a 34px height and
   a 3px margin, which stood it 11px under the stage name (board 2px). */
.cn-look-board .column-value.column-value {
	min-height: 0;
	margin: 0;
	line-height: normal;
}

.cn-look-board .column-probability {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.cn-look-board .kanban-column__body {
	gap: 12px;
	padding: 0;
}

.kanban-closed {
	display: flex;
	gap: 8px;
	margin-inline-start: 8px;
	flex-shrink: 0;
}

.kanban-closed-column {
	min-width: 100px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 12px;
	cursor: pointer;
	text-align: center;
	transition: background 0.15s;
}

.kanban-closed-column:hover {
	background: var(--color-background-hover);
}

.kanban-closed-column.expanded {
	min-width: 240px;
}

.closed-title {
	font-weight: 700;
	font-size: 12px;
	letter-spacing: 0.5px;
}

.closed-count {
	display: block;
	font-size: 18px;
	font-weight: 700;
	margin-top: 4px;
	color: var(--color-text-maxcontrast);
}

.closed-items {
	margin-top: 12px;
	display: flex;
	flex-direction: column;
	gap: 1px;
}

/* Covers the collapsed column, so a card can land anywhere on it. */
.kanban-closed-column {
	position: relative;
}

.closed-drop-zone {
	position: absolute;
	inset: 0;
}

/* See dropListClass(): where the placeholder would promise a position the
   column's order does not keep, it is hidden and the column lights up as the
   target. That includes the card's own column once it has been elsewhere, and
   dropping there leaves the card where it was. */
.kanban-drop--target > .pipeline-card--ghost {
	display: none;
}

.kanban-column:has(.kanban-drop--target > .pipeline-card--ghost),
.kanban-closed-column:has(.kanban-drop--target > .pipeline-card--ghost) {
	background: var(--color-primary-element-light);
}

.pipeline-card--ghost {
	opacity: 0.4;
}

.pipeline-card--chosen {
	box-shadow: 0 2px 8px var(--color-box-shadow);
}

.pipeline-board__list {
	flex: 1;
	overflow: auto;
}

.list-table {
	width: 100%;
	border-collapse: collapse;
}

.list-table th {
	text-align: start;
	padding: 10px 12px;
	font-size: 12px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	color: var(--color-text-maxcontrast);
	border-bottom: 2px solid var(--color-border);
	white-space: nowrap;
	user-select: none;
}

.list-table .sort-button {
	display: inline-flex;
	align-items: center;
	padding: 0;
	border: none;
	background: none;
	font: inherit;
	color: inherit;
	cursor: pointer;
}

.list-table .sort-button:hover {
	color: var(--color-main-text);
}

.list-table .sort-button:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.sort-indicator {
	font-size: 10px;
	margin-inline-start: 4px;
}

.list-row {
	cursor: pointer;
	transition: background 0.15s;
}

.list-row:hover {
	background: var(--color-background-hover);
}

.list-row td {
	padding: 10px 12px;
	font-size: 13px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.list-title {
	font-weight: 600;
}

.entity-badge {
	display: inline-block;
	padding: 1px 6px;
	border-radius: 4px;
	font-size: 10px;
	font-weight: 700;
	letter-spacing: 0.5px;
}

.badge--lead {
	background: var(--color-primary-element-light, #dbeafe);
	color: var(--color-primary-element-light-text, #1d4ed8);
	border: 1px solid var(--color-primary-element, #93c5fd);
}

.badge--request {
	background: var(--color-warning-light, #ffedd5);
	color: var(--color-warning-text, #c2410c);
	border: 1px solid var(--color-warning, #fdba74);
}

.overdue-date {
	color: var(--color-error);
	font-weight: 600;
}

.list-row--overdue {
	background: rgba(220, 38, 38, 0.04);
}

.stale-badge {
	display: inline-block;
	padding: 1px 6px;
	border-radius: 4px;
	font-size: 10px;
	font-weight: 700;
	background: var(--color-warning-light, #fff7ed);
	color: var(--color-warning-text, #c2410c);
	border: 1px solid var(--color-warning, #fdba74);
	margin-inline-start: 6px;
	vertical-align: middle;
}

.aging-badge {
	display: inline-block;
	padding: 1px 5px;
	border-radius: 4px;
	font-size: 11px;
	font-weight: 600;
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

.list-empty {
	padding: 40px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

/* Phone: the header wraps and the columns scroll inside the board, so the
   page itself never scrolls sideways (platform-phone-on-the-road). */
@media (max-width: 600px) {
	.pipeline-board {
		padding: 12px;
		min-width: 0;
		max-width: 100%;
	}

	.pipeline-board__header,
	.pipeline-board__controls {
		flex-wrap: wrap;
		gap: 8px;
	}

	.pipeline-board__controls,
	.pipeline-selector,
	.show-filter,
	.pipeline-search {
		width: 100%;
		min-width: 0;
	}

	.pipeline-board__columns,
	.pipeline-board__list {
		max-width: 100%;
		min-width: 0;
	}
}

@media (prefers-reduced-motion: reduce) {
	.kanban-closed-column,
	.list-row {
		transition: none;
	}
}
</style>
