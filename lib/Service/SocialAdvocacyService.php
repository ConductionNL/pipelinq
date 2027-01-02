<?php

/**
 * Pipelinq SocialAdvocacyService.
 *
 * The path for accounts no application may post to.
 *
 * This is not a workaround for a missing permission. Meta's platform policy is
 * that a personal Facebook profile and a personal Instagram account cannot be
 * written to by any application, at any tier of review, ever. No filing
 * changes it. The honest design is to stop trying: Pipelinq prepares the text
 * and the media, notifies the person whose account it is, gives them a copy
 * action and a deep link into the network's own composer, and records the
 * share when they say they posted it.
 *
 * NOTHING LEAVES THE INSTANCE ON THIS PATH. No credential is resolved, no
 * broker call is made, and no consent record is involved: asking a colleague
 * to post something is a Nextcloud notification to a colleague, not an
 * outbound message to a contact, so the marketing consent ledger has no part
 * in it.
 *
 * Only the owner confirms. A colleague marking somebody else's share as done
 * would put a number in a report that traces back to a post that does not
 * exist.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-an-account-no-application-may-post-to-asks-its-owner-to-share
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\SocialAdvocacyServiceInterface;
use OCA\Pipelinq\Service\Social\SocialAdapterLookupInterface;
use OCA\Pipelinq\Service\Social\SocialPublicationStore;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use Override;

/**
 * The prepared-share path for accounts that cannot be posted to.
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-an-account-no-application-may-post-to-asks-its-owner-to-share
 */
class SocialAdvocacyService implements SocialAdvocacyServiceInterface {
	/**
	 * The notification subject sent to an account's owner.
	 *
	 * @var string
	 */
	public const SUBJECT_SHARE_REQUESTED = 'social_share_requested';

	/**
	 * Constructor.
	 *
	 * @param SocialPublicationStore $publications The per-account result rows.
	 * @param SocialAccountService $accounts The account lifecycle and its ownership guard.
	 * @param SocialAdapterLookupInterface $registry The network adapters, for the composer deep link.
	 * @param NotificationService $notifications Nextcloud notifications.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SocialPublicationStore $publications,
		private readonly SocialAccountService $accounts,
		private readonly SocialAdapterLookupInterface $registry,
		private readonly NotificationService $notifications,
	) {
	}//end __construct()

	/**
	 * Ask an account's owner to post it themselves.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 * @param array<string, mixed> $account The account it belongs to.
	 * @param array<string, mixed> $post The post being shared.
	 * @param SocialPublishRequest $request The resolved text and link.
	 *
	 * @return array<string, mixed>|null The updated publication, or null.
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-an-account-no-application-may-post-to-asks-its-owner-to-share
	 */
	public function requestShare(array $publication, array $account, array $post, SocialPublishRequest $request): ?array {
		return $this->shareRequested(share: ['publication' => $publication, 'account' => $account, 'post' => $post], request: $request);
	}//end requestShare()

	/**
	 * Mark a publication as awaiting its owner's share and notify that owner.
	 *
	 * @param array{publication: array<string, mixed>, account: array<string, mixed>, post: array<string, mixed>} $share   The
	 *        publication row, the account it belongs to and the post being shared.
	 * @param SocialPublishRequest                                                                              $request The
	 *        resolved text and link.
	 *
	 * @return array<string, mixed>|null The updated publication, or null.
	 */
	private function shareRequested(array $share, SocialPublishRequest $request): ?array {
		$prepared = $this->asAwaitingShare(publication: $share['publication'], request: $request);
		$saved = $this->publications->save(publication: $prepared);
		$owner = trim((string)($share['account']['ownerUserId'] ?? ''));
		if ($owner === '') {
			return $saved;
		}

		$this->notifications->sendNotification(
			userId: $owner,
			subject: self::SUBJECT_SHARE_REQUESTED,
			parameters: $this->shareParameters(account: $share['account'], post: $share['post']) + ['body' => $request->bodyWithLink()],
			objectType: 'socialPublication', objectId: $this->publications->idOf(publication: $saved ?? $prepared),
		);

		return $saved;
	}//end shareRequested()

	/**
	 * The publication waiting for its share, with the words and media it
	 * asks for. The words are FROZEN here rather than rebuilt when the person
	 * opens the notification: editing the post afterwards must not change
	 * what somebody was asked to post.
	 *
	 * @param array<string, mixed> $publication The opened publication.
	 * @param SocialPublishRequest $request     The resolved request.
	 *
	 * @return array<string, mixed>
	 */
	private function asAwaitingShare(array $publication, SocialPublishRequest $request): array {
		$publication['status'] = SocialPublicationStore::AWAITING_SHARE;
		$publication['sharePromptedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$publication['preparedBody'] = $request->bodyWithLink();
		$publication['preparedMedia'] = $request->media;
		$publication['failureCode'] = '';
		$publication['failureReason'] = '';

		return $publication;
	}//end asAwaitingShare()

	/**
	 * The share notification's account and post parameters.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param array<string, mixed> $post    The post.
	 *
	 * @return array{handle: string, network: string, title: string}
	 */
	private function shareParameters(array $account, array $post): array {
		return [
			'handle' => (string)($account['handle'] ?? ''),
			'network' => (string)($account['network'] ?? ''),
			'title' => (string)($post['title'] ?? ''),
		];
	}//end shareParameters()

	/**
	 * Everything the owner needs to post it: the prepared text, the media and
	 * a deep link into the network's own composer.
	 *
	 * @param string $publicationId The publication.
	 * @param string $uid The caller.
	 *
	 * @return array{error?: string, share?: array<string, mixed>} The bundle, or an error.
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-an-account-no-application-may-post-to-asks-its-owner-to-share
	 */
	#[Override]
	public function shareBundle(string $publicationId, string $uid): array {
		$context = $this->authorised(publicationId: $publicationId, uid: $uid);
		if (isset($context['error']) === true) {
			return ['error' => $context['error']];
		}

		$share = $this->shareOf(publication: $context['publication'], account: $context['account']);
		return ['share' => ['publicationId' => $publicationId] + $share];
	}//end shareBundle()

	/**
	 * The frozen share of a publication: network, handle, status, the
	 * prepared words and media, and the network's composer link.
	 *
	 * @param array<string, mixed> $publication The publication.
	 * @param array<string, mixed> $account     Its account.
	 *
	 * @return array{network: string, handle: string, status: string, body: string, media: array<mixed>, composerUrl: string}
	 */
	private function shareOf(array $publication, array $account): array {
		$network = (string)($account['network'] ?? '');
		$adapter = $this->registry->forNetwork(network: $network);
		$body = (string)($publication['preparedBody'] ?? '');
		$request = new SocialPublishRequest(network: $network, body: $body, handle: (string)($account['handle'] ?? ''));
		return [
			'network' => $network,
			'handle' => (string)($account['handle'] ?? ''),
			'status' => (string)($publication['status'] ?? ''),
			'body' => $request->body,
			'media' => $this->preparedMedia(publication: $publication),
			'composerUrl' => ($adapter?->composerUrl(request: $request) ?? ''),
		];
	}//end shareOf()

	/**
	 * The publication's frozen media; none when they are not a list.
	 *
	 * @param array<string, mixed> $publication The publication.
	 *
	 * @return array<mixed>
	 */
	private function preparedMedia(array $publication): array {
		$media = ($publication['preparedMedia'] ?? []);
		if (is_array($media) === false) {
			return [];
		}

		return $media;
	}//end preparedMedia()

	/**
	 * Record that the owner posted it.
	 *
	 * @param string $publicationId The publication.
	 * @param string $uid The caller, who must be the account's owner or an administrator.
	 * @param string $url Where it landed, when they know.
	 *
	 * @return array{error?: string, publication?: array<string, mixed>} The updated row, or an error.
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-an-account-no-application-may-post-to-asks-its-owner-to-share
	 */
	#[Override]
	public function confirmShare(string $publicationId, string $uid, string $url = ''): array {
		return $this->shareConfirmed(caller: ['publicationId' => $publicationId, 'uid' => $uid], url: $url);
	}//end confirmShare()

	/**
	 * Record that the owner posted a publication, when the caller may.
	 *
	 * @param array{publicationId: string, uid: string} $caller The publication and the caller, who must be the account's owner
	 *                                                          or an administrator.
	 * @param string                                    $url    Where it landed, when they know.
	 *
	 * @return array{error?: string, publication?: array<string, mixed>} The updated row, or an error.
	 */
	private function shareConfirmed(array $caller, string $url): array {
		$context = $this->authorised(publicationId: $caller['publicationId'], uid: $caller['uid']);
		if (isset($context['error']) === true) {
			return ['error' => $context['error']];
		}

		return $this->recordShare(publication: $context['publication'], url: $url);
	}//end shareConfirmed()

	/**
	 * Mark a publication waiting for its share as shared now, with the share's URL when given.
	 *
	 * @param array<string, mixed> $publication The authorised publication.
	 * @param string               $url         The URL of the share, or ''.
	 *
	 * @return array<string, mixed> `publication` on success, `error` otherwise.
	 */
	private function recordShare(array $publication, string $url): array {
		if ((string)($publication['status'] ?? '') !== SocialPublicationStore::AWAITING_SHARE) {
			return ['error' => 'This publication is not waiting for a share.'];
		}

		$publication['status'] = SocialPublicationStore::SHARED;
		$publication['publishedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		if (trim($url) !== '') {
			$publication['url'] = trim($url);
		}

		$saved = $this->publications->save(publication: $publication);
		if ($saved === null) {
			return ['error' => 'The share could not be recorded.'];
		}

		return ['publication' => $saved];
	}//end recordShare()

	/**
	 * Load the publication and its account, and refuse a caller who is neither
	 * the owner nor an administrator.
	 *
	 * @param string $publicationId The publication.
	 * @param string $uid The caller.
	 *
	 * @return array<string, mixed> Either an `error`, or `publication` and `account`.
	 */
	private function authorised(string $publicationId, string $uid): array {
		$publication = $this->publications->find(publicationId: $publicationId);
		if ($publication === null) {
			return ['error' => 'That publication does not exist.'];
		}

		$account = $this->accounts->getAccount(accountId: (string)($publication['accountId'] ?? ''));
		if ($account === null) {
			return ['error' => 'That publication has no account.'];
		}

		if ($this->accounts->mayActOn(uid: $uid, account: $account) === false) {
			return ['error' => 'This share belongs to somebody else.'];
		}

		return ['publication' => $publication, 'account' => $account];
	}//end authorised()
}//end class
