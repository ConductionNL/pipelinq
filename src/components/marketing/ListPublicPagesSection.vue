<!--
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.

  The public pages of a mailing list: still previews of the four pages a
  reader reaches without signing in, through the links in the mails (after
  signing up, after confirming, before unsubscribing, and for a link that no
  longer works), each with the line that says what the page guarantees. It
  shows the pages; it changes nothing. Board PqMailingList, side card
  "Openbare pagina's van deze lijst".

  @spec openspec/specs/marketing-lists/spec.md#requirement-the-preference-centre-shows-and-saves-a-subscribers-lists
-->
<template>
	<div class="list-pages" data-testid="list-public-pages">
		<div
			v-for="page in pages"
			:key="page.id"
			class="list-pages__frame"
			:data-testid="`list-public-page-${page.id}`"
			aria-hidden="true">
			<p class="list-pages__address">
				{{ address }}
			</p>
			<div class="list-pages__page">
				<strong class="list-pages__heading">{{ page.heading }}</strong>
				<span class="list-pages__body">{{ page.body }}</span>
				<span v-if="page.buttons" class="list-pages__buttons">
					<span class="list-pages__button list-pages__button--primary">{{
						page.buttons[0]
					}}</span>
					<span class="list-pages__button">{{ page.buttons[1] }}</span>
				</span>
				<span v-if="page.note" class="list-pages__note">{{
					page.note
				}}</span>
			</div>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

export default {
	name: 'ListPublicPagesSection',

	props: {
		/** The list's name, as the confirmed and unsubscribe pages name it. */
		listName: {
			type: String,
			default: '',
		},
	},

	computed: {
		/**
		 * The address the public pages share, without a token.
		 *
		 * @return {string} The address as a reader sees it.
		 * @spec openspec/specs/marketing-lists/spec.md#requirement-the-preference-centre-shows-and-saves-a-subscribers-lists
		 */
		address() {
			return window.location.host + generateUrl('/apps/pipelinq/api/lists/…')
		},

		/**
		 * The four pages, in the order a reader meets them.
		 *
		 * @return {Array<{id: string, heading: string, body: string, note?: string, buttons?: string[]}>} The pages.
		 * @spec openspec/specs/marketing-lists/spec.md#requirement-the-preference-centre-shows-and-saves-a-subscribers-lists
		 */
		pages() {
			const name =
				this.listName !== '' ? this.listName : t('pipelinq', 'this list')
			return [
				{
					id: 'check-mail',
					heading: t('pipelinq', 'Check your mail'),
					body: t(
						'pipelinq',
						'We have sent a confirmation mail to the address you entered. Click the link in it to complete your sign-up.',
					),

					note: t(
						'pipelinq',
						'The same text whether the address was known or not; the page gives nothing away.',
					),
				},
				{
					id: 'confirmed',
					heading: t('pipelinq', 'Your sign-up is confirmed'),
					body: t(
						'pipelinq',
						'From now on you receive {list}. You can unsubscribe through the link at the bottom of every message.',
						{ list: name },
					),
				},
				{
					id: 'unsubscribe',
					heading: t('pipelinq', 'Unsubscribe from {list}', {
						list: name,
					}),

					body: t(
						'pipelinq',
						'Do you no longer want to receive messages from this list?',
					),

					buttons: [
						t('pipelinq', 'Yes, unsubscribe me'),
						t('pipelinq', 'No, stay subscribed'),
					],

					note: t('pipelinq', 'One click; no signing in.'),
				},
				{
					id: 'expired',
					heading: t('pipelinq', 'This link no longer works'),
					body: t(
						'pipelinq',
						'The link has expired or is not valid. Ask for a new one through the sign-up form, or use the link from a more recent message.',
					),

					note: t(
						'pipelinq',
						'Names no list and no address; the public pages give nothing away.',
					),
				},
			]
		},
	},
}
</script>

<style scoped lang="scss">
.list-pages {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.list-pages__frame {
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
	overflow: hidden;
	background: var(--color-background-dark);
}

.list-pages__address {
	margin: 0;
	padding: 6px 10px;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.list-pages__page {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 16px;
	background: var(--color-main-background);
}

.list-pages__heading {
	font-size: 16px;
}

.list-pages__body {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

.list-pages__note {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.list-pages__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	align-items: center;
}

.list-pages__button {
	display: inline-flex;
	align-items: center;
	box-sizing: border-box;
	height: 40px;
	padding: 0 16px;
	border: 1px solid var(--color-border-dark);
	border-radius: 8px;
	font-size: 14px;
	font-weight: 600;
	white-space: nowrap;
}

.list-pages__button--primary {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
}
</style>
