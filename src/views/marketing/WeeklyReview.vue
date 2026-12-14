<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.

  The weekly marketing review (marketing-integrated-campaigns, ADR-112): what
  moved last week, what to try, and three topic ideas.

  🔴 ONE FETCH. GET /api/weekly-review returns the whole record and this page
  paints from it. pipelinq#1781 fixed a page that asked the server once per
  object before it rendered anything.

  🔴 A SOURCE THIS TENANT HOLDS NOTHING FOR IS SHOWN AS ABSENT, NEVER AS A
  ZERO. A quiet week and an unconnected Search Console both render as no
  line; the review names which is which, and so does this page.

  @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
-->
<template>
	<div class="weekly-review">
		<CnPageHeader
			:title="t('pipelinq', 'Weekly review')"
			:description="subtitle">
			<template #extra>
				<div class="weekly-review__header-actions">
					<NcButton
						variant="secondary"
						data-testid="weekly-review-refresh"
						:disabled="loading"
						@click="regenerate">
						<template #icon>
							<Refresh :size="18" />
						</template>
						{{ t('pipelinq', 'Compose again') }}
					</NcButton>
					<CnBuildiqEditButton />
				</div>
			</template>
		</CnPageHeader>

		<NcLoadingIcon v-if="loading" :size="32" />

		<NcEmptyContent
			v-else-if="!review"
			data-testid="weekly-review-empty"
			:name="t('pipelinq', 'No review yet')"
			:description="
				t(
					'pipelinq',
					'Send a mailing, publish a post or connect Search Console, and last week\'s numbers appear here.',
				)
			">
			<template #icon>
				<CalendarWeek :size="20" />
			</template>
		</NcEmptyContent>

		<div v-else class="weekly-review__body" data-testid="weekly-review-body">
			<section class="weekly-review__card">
				<h3 class="weekly-review__week">
					{{ t('pipelinq', 'Week of {week}', { week: weekLabel }) }}
				</h3>
				<p class="weekly-review__summary">{{ review.summary }}</p>
				<p
					v-if="agentAuthored"
					class="weekly-review__agent"
					data-testid="weekly-review-agent-mark">
					{{
						generatedLabel
							? t(
									'pipelinq',
									'An agent wrote this summary: {agent}, on {when}',
									{
										agent: review.agentAuthoredBy,
										when: generatedLabel,
									},
								)
							: t('pipelinq', 'An agent wrote this summary: {agent}', {
									agent: review.agentAuthoredBy,
								})
					}}
				</p>
			</section>

			<NcNoteCard
				v-if="degraded.length > 0"
				class="weekly-review__notice"
				type="warning"
				data-testid="weekly-review-degraded">
				{{
					t(
						'pipelinq',
						'These sources hold nothing yet, so their absence here is missing data and not a zero: {sources}',
						{ sources: degraded.join(', ') },
					)
				}}
			</NcNoteCard>

			<div class="weekly-review__pair">
				<section class="weekly-review__card">
					<h3>{{ t('pipelinq', 'What moved') }}</h3>
					<ul
						class="weekly-review__lines"
						data-testid="weekly-review-highlights">
						<li
							v-for="(line, index) in highlights"
							:key="`h${index}`"
							class="weekly-review__highlight">
							<ArrowUp
								v-if="line.direction === 'up'"
								class="weekly-review__direction weekly-review__direction--up"
								:size="16"
								:title="
									t('pipelinq', 'Higher than the week before')
								" />
							<ArrowDown
								v-else-if="line.direction === 'down'"
								class="weekly-review__direction weekly-review__direction--down"
								:size="16"
								:title="
									t('pipelinq', 'Lower than the week before')
								" />
							<span>{{ line.text }}</span>
						</li>
						<li
							v-if="highlights.length === 0"
							class="weekly-review__none">
							{{
								t(
									'pipelinq',
									'Nothing moved that the sources can show.',
								)
							}}
						</li>
					</ul>
				</section>
				<section class="weekly-review__card">
					<h3>{{ t('pipelinq', 'What to try') }}</h3>
					<ul
						class="weekly-review__lines"
						data-testid="weekly-review-suggestions">
						<li
							v-for="(line, index) in review.suggestions"
							:key="`s${index}`">
							{{ line }}
						</li>
						<li
							v-if="
								!review.suggestions
								|| review.suggestions.length === 0
							"
							class="weekly-review__none">
							{{ t('pipelinq', 'No suggestions this week.') }}
						</li>
					</ul>
				</section>
			</div>

			<section class="weekly-review__card">
				<h3>{{ t('pipelinq', 'Ideas for topics') }}</h3>
				<ul class="weekly-review__ideas" data-testid="weekly-review-ideas">
					<li
						v-for="(line, index) in review.topicIdeas"
						:key="`i${index}`">
						<CnStatusBadge :label="line" variant="info" size="small" />
					</li>
				</ul>
				<p
					v-if="!review.topicIdeas || review.topicIdeas.length === 0"
					class="weekly-review__none">
					{{ t('pipelinq', 'No topic ideas this week.') }}
				</p>
			</section>
		</div>

		<p v-if="error" class="weekly-review__error" role="alert">{{ error }}</p>
	</div>
</template>

<script>
import {
	CnBuildiqEditButton,
	CnPageHeader,
	CnStatusBadge,
} from '@conduction/nextcloud-vue'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import ArrowDown from 'vue-material-design-icons/ArrowDown.vue'
import ArrowUp from 'vue-material-design-icons/ArrowUp.vue'
import CalendarWeek from 'vue-material-design-icons/CalendarWeek.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import {
	degradedSources,
	highlightLines,
	isAgentAuthored,
} from '../../services/journeyLabels.js'
import {
	fetchWeeklyReview,
	generateWeeklyReview,
} from '../../services/journeysApi.js'

export default {
	name: 'WeeklyReviewView',
	components: {
		ArrowDown,
		ArrowUp,
		CalendarWeek,
		CnBuildiqEditButton,
		CnPageHeader,
		CnStatusBadge,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		Refresh,
	},

	data() {
		return {
			loading: true,
			error: '',
			review: null,
		}
	},

	computed: {
		/**
		 * The line under the title: today's date and what the review covers.
		 *
		 * @return {string}
		 * @spec exclude presentational subtitle of the weekly review
		 */
		subtitle() {
			const today = new Intl.DateTimeFormat(
				getCanonicalLocale() || undefined,
				{
					weekday: 'long',
					day: 'numeric',
					month: 'long',
					year: 'numeric',
				},
			).format(new Date())
			const lead = today.charAt(0).toUpperCase() + today.slice(1)
			return `${lead} · ${this.t('pipelinq', 'newsletters, posts and search traffic of last week')}`
		},

		/**
		 * The first day of the reviewed week as day and month ("28 september").
		 *
		 * @return {string}
		 * @spec exclude presentational week label of the weekly review
		 */
		weekLabel() {
			const raw = this.review?.weekStarting
			const date = raw ? new Date(raw) : null
			if (date === null || Number.isNaN(date.getTime())) {
				return raw || ''
			}
			return new Intl.DateTimeFormat(getCanonicalLocale() || undefined, {
				day: 'numeric',
				month: 'long',
			}).format(date)
		},

		/**
		 * @return {boolean} Whether an agent wrote the summary (ADR-088).
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-narrative-mark-has-storage-and-a-renderer-and-no-writer-yet
		 */
		agentAuthored() {
			return isAgentAuthored(this.review)
		},

		/**
		 * When the review was written, as the agent line names it
		 * ("maandag 5 oktober om 07:00"); '' without a valid generatedAt.
		 *
		 * @return {string} The moment in words.
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
		 */
		generatedLabel() {
			const date = this.review?.generatedAt
				? new Date(this.review.generatedAt)
				: null
			if (date === null || Number.isNaN(date.getTime())) {
				return ''
			}
			return new Intl.DateTimeFormat(getCanonicalLocale() || undefined, {
				weekday: 'long',
				day: 'numeric',
				month: 'long',
				hour: '2-digit',
				minute: '2-digit',
				hourCycle: 'h23',
			}).format(date)
		},

		/**
		 * @return {Array<string>} The sources this instance could not read.
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
		 */
		degraded() {
			return degradedSources(this.review)
		},

		/**
		 * @return {Array<{text: string, direction: string}>} The highlight lines with their direction.
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
		 */
		highlights() {
			return highlightLines(this.review)
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * Read the review, in one request.
		 *
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
		 */
		async load() {
			this.loading = true
			try {
				this.review = await fetchWeeklyReview()
			} catch (e) {
				this.error =
					e?.response?.data?.error
					|| this.t('pipelinq', 'Could not read the weekly review.')
			}
			this.loading = false
		},

		/**
		 * Compose last week's numbers again.
		 *
		 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
		 */
		async regenerate() {
			this.loading = true
			this.error = ''
			try {
				this.review = await generateWeeklyReview()
			} catch (e) {
				this.error =
					e?.response?.data?.error
					|| this.t('pipelinq', 'Could not compose the weekly review.')
			}
			this.loading = false
		},
	},
}
</script>

<style scoped>
.weekly-review {
	display: flex;
	flex-direction: column;
	gap: 20px;
	/* The title at 96, as the Dq page headers (28px under the content top). */
	padding: 28px 28px 24px;
}

.weekly-review__header-actions {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	gap: 10px;
}

.weekly-review__none {
	color: var(--color-text-maxcontrast);
}

.weekly-review__body {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.weekly-review__card {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 20px 22px;
}

.weekly-review__card h3 {
	margin: 0 0 12px;
	font-size: 1.1rem;
	font-weight: 700;
	line-height: normal;
}

.weekly-review__notice.notecard {
	margin: 0;
	border-inline-start: 0;
	border-radius: 8px;
	background: var(--cn-board-notice-bg, var(--color-warning-light, #fff4e5));
	color: var(--cn-board-notice-ink, var(--color-warning-text));
}

.weekly-review__pair {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
	gap: 20px;
	align-items: start;
}

.weekly-review__summary {
	font-size: 1.15rem;
	line-height: 1.6;
	margin: 0 0 12px;
}

.weekly-review__agent {
	color: var(--color-text-maxcontrast);
	font-size: 0.85rem;
	margin: 0;
}

.weekly-review__lines {
	list-style: none;
	margin: 0;
	padding: 0;
}

.weekly-review__lines li {
	border-top: 1px solid var(--color-border);
	padding: 10px 0;
}

.weekly-review__ideas {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	list-style: none;
	margin: 0;
	padding: 0;
}

.weekly-review__error {
	color: var(--color-error-text, var(--color-error));
}

.weekly-review__highlight {
	display: flex;
	align-items: center;
	gap: 12px;
}

.weekly-review__direction {
	flex: none;
}

.weekly-review__direction--up {
	color: var(--color-success-text, var(--color-success));
}

.weekly-review__direction--down {
	color: var(--color-error-text, var(--color-error));
}
</style>
