<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<NcSettingsSection
		:name="t('pipelinq', 'Agent Profiles')"
		:description="
			t('pipelinq', 'Assign skills and configure routing for agents')
		">
		<NcLoadingIcon v-if="loading" />

		<div v-else class="agent-settings cn-settings-list">
			<div
				v-for="profile in profiles"
				:key="profile.id"
				class="agent-item"
				:class="{ 'cn-settings-row': editingId !== profile.id }">
				<div v-if="editingId !== profile.id" class="agent-item__display">
					<div class="agent-item__info">
						<span class="agent-name">{{ profile.userId }}</span>
						<CnStatusBadge
							v-if="profile.isAvailable === false"
							variant="warning"
							:label="t('pipelinq', 'Unavailable')"
							class="agent-availability" />
						<CnStatusBadge
							v-if="profile.pauseLeadAssignment === true"
							variant="warning"
							:label="t('pipelinq', 'Paused for new leads')"
							class="agent-availability" />
						<span class="agent-meta">
							{{
								getSkillNames(profile).join(', ')
								|| t('pipelinq', 'No skills')
							}}
							·
							{{
								n(
									'pipelinq',
									'max {n} item',
									'max {n} items',
									profile.maxConcurrent || 10,
									{
										n: profile.maxConcurrent || 10,
									},
								)
							}}
						</span>
					</div>
					<div class="agent-item__actions cn-settings-row-actions">
						<NcButton @click="startEdit(profile)">
							{{ t('pipelinq', 'Edit') }}
						</NcButton>
						<NcButton variant="error" @click="askDelete(profile)">
							{{ t('pipelinq', 'Delete') }}
						</NcButton>
					</div>
				</div>

				<div v-else class="agent-item__edit">
					<div class="edit-field">
						<label for="agent-edit-user-id">{{
							t('pipelinq', 'User ID')
						}}</label>
						<input
							id="agent-edit-user-id"
							v-model="editForm.userId"
							type="text"
							:disabled="!!editForm.id" />
					</div>
					<div class="edit-field">
						<label>{{ t('pipelinq', 'Skills') }}</label>
						<div class="skill-checkboxes">
							<label
								v-for="skill in allSkills"
								:key="skill.id"
								class="skill-checkbox">
								<input
									type="checkbox"
									:checked="
										(editForm.skills || []).includes(skill.id)
									"
									@change="
										toggleSkill(skill.id, $event.target.checked)
									" />
								{{ skill.title }}
							</label>
						</div>
					</div>
					<div class="edit-row">
						<div class="edit-field">
							<label for="agent-edit-max-concurrent">{{
								t('pipelinq', 'Max concurrent items')
							}}</label>
							<input
								id="agent-edit-max-concurrent"
								v-model.number="editForm.maxConcurrent"
								type="number"
								min="1" />
						</div>
						<div class="edit-field">
							<label>
								<input
									v-model="editForm.isAvailable"
									type="checkbox" />
								{{ t('pipelinq', 'Available for routing') }}
							</label>
						</div>
					</div>
					<div class="edit-row">
						<div class="edit-field">
							<label for="agent-edit-lead-cap">{{
								t('pipelinq', 'Most new leads in 30 days')
							}}</label>
							<input
								id="agent-edit-lead-cap"
								v-model.number="editForm.leadCapPer30Days"
								type="number"
								min="1"
								:placeholder="t('pipelinq', 'No limit')" />
						</div>
						<div class="edit-field">
							<label>
								<input
									v-model="editForm.pauseLeadAssignment"
									type="checkbox" />
								{{ t('pipelinq', 'Pause lead assignment') }}
							</label>
						</div>
					</div>
					<div class="edit-actions">
						<NcButton @click="cancelEdit">
							{{ t('pipelinq', 'Cancel') }}
						</NcButton>
						<NcButton variant="primary" @click="saveEdit">
							{{ t('pipelinq', 'Save') }}
						</NcButton>
					</div>
				</div>
			</div>

			<div class="agent-add">
				<NcButton @click="addProfile">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('pipelinq', 'Add agent profile') }}
				</NcButton>
			</div>
		</div>
		<CnDeleteDialog
			v-if="deleting"
			ref="deleteDialog"
			:item="deleting"
			nameField="userId"
			:dialogTitle="t('pipelinq', 'Delete agent profile')"
			@confirm="confirmDelete"
			@close="deleting = null" />
	</NcSettingsSection>
</template>

<script>
import { CnDeleteDialog, CnStatusBadge } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon, NcSettingsSection } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import { useAgentProfilesStore } from '../../store/modules/agentProfiles.js'
import { useSkillsStore } from '../../store/modules/skills.js'
import { profileToSave } from '../../utils/agentProfileForm.js'
import inlineEditRowsMixin from './inlineEditRowsMixin.js'

export default {
	name: 'AgentProfileSettings',
	components: {
		Plus,
		CnDeleteDialog,
		CnStatusBadge,
		NcButton,
		NcLoadingIcon,
		NcSettingsSection,
	},

	mixins: [inlineEditRowsMixin],

	computed: {
		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-9
		 */
		profilesStore() {
			return useAgentProfilesStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-11
		 */
		skillsStore() {
			return useSkillsStore()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-6
		 */
		loading() {
			return this.profilesStore.loading
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-8
		 */
		profiles() {
			return this.profilesStore.profiles
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-2
		 */
		allSkills() {
			return this.skillsStore.skills
		},
	},

	/**
	 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-7
	 */
	mounted() {
		this.profilesStore.fetchProfiles()
		this.skillsStore.fetchSkills()
	},

	methods: {
		/**
		 * @param {object} profile The agent profile whose skills to name.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-5
		 */
		getSkillNames(profile) {
			if (!profile.skills || !this.allSkills.length) return []
			return profile.skills
				.map((id) => this.allSkills.find((s) => s.id === id))
				.filter(Boolean)
				.map((s) => s.title)
		},

		/**
		 * @param {object} profile The agent profile to edit.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-12
		 */
		startEdit(profile) {
			this.editingId = profile.id
			this.editForm = { ...profile }
		},

		/**
		 * @param {string} skillId Identifier of the skill.
		 * @param {boolean} checked Whether the skill is now selected.
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-13
		 */
		toggleSkill(skillId, checked) {
			const skills = [...(this.editForm.skills || [])]
			if (checked) {
				if (!skills.includes(skillId)) skills.push(skillId)
			} else {
				const idx = skills.indexOf(skillId)
				if (idx >= 0) skills.splice(idx, 1)
			}
			this.editForm = { ...this.editForm, skills }
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-10
		 */
		async saveEdit() {
			await this.profilesStore.saveProfile(profileToSave(this.editForm))
			this.cancelEdit()
		},

		/**
		 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-settings-ui/tasks.md#task-1
		 */
		async addProfile() {
			const userId = prompt(t('pipelinq', 'Enter Nextcloud user ID:'))
			if (!userId) return
			await this.profilesStore.saveProfile({
				userId,
				skills: [],
				maxConcurrent: 10,
				isAvailable: true,
			})
		},

		/**
		 * Delete the row the dialog asked about, and tell the dialog how it went.
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-a-delete-on-the-admin-page-asks-in-a-dialog
		 */
		async confirmDelete() {
			const deleted = await this.profilesStore.deleteProfile(this.deleting.id)
			this.$refs.deleteDialog?.setResult(
				deleted
					? { success: true }
					: {
							error:
								this.profilesStore.error
								|| t('pipelinq', 'Deleting failed.'),
						},
			)
		},
	},
}
</script>

<style scoped src="./inlineEditRows.css"></style>

<style scoped lang="scss">
@use '../../assets/scss/shared-rules.scss' as *;

.agent-settings {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.agent-item {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 12px 16px;
}

.agent-item__display {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16px;
}

.agent-name {
	font-weight: 700;
}

.agent-availability {
	margin-inline-start: 8px;
}

.agent-meta {
	@include meta-line;
}

.agent-item__actions {
	display: flex;
	gap: 4px;
	flex-shrink: 0;
}

.agent-item__edit {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.edit-field input[type='text'],
.edit-field input[type='number'] {
	padding: 6px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.edit-row {
	display: flex;
	gap: 16px;
}

.skill-checkboxes {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.skill-checkbox {
	display: flex;
	align-items: center;
	gap: 4px;
	font-size: 13px;
	font-weight: normal !important;
}

.agent-add {
	margin-top: 8px;
}
</style>
