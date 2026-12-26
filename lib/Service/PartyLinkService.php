<?php

/**
 * Pipelinq PartyLinkService.
 *
 * The one write path for a party link, so the picker, an import, an API call
 * and a flow are all judged by the same rule. A second write path is how a
 * rule stops being one.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PartyLinkServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\ValidationRefusal;
use OCA\Pipelinq\Util\PartyObjectRead;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Write and end party links, under the registry's rule.
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-kind-declared-single-shall-refuse-a-second-holder-on-one-record-req-pkr-005
 */
class PartyLinkService implements PartyLinkServiceInterface {
	use PartyObjectRead;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config, holding the schema ids.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param PartyKindRegistryService $registry The vocabulary and the rule.
	 * @param LoggerInterface $logger PSR logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly PartyKindRegistryService $registry,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Link a party to a record under a kind.
	 *
	 * @param string $recordType The `<app>:<schema>:<type>` literal.
	 * @param string $recordId The record.
	 * @param string $party The party.
	 * @param string $kind The party kind code.
	 *
	 * @return array<string, mixed> `status` plus either `partyLink` or `error`.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
	 */
	public function link(string $recordType, string $recordId, string $party, string $kind): array {
		$draft = ['party' => trim($party), 'kind' => trim($kind), 'recordType' => trim($recordType), 'recordId' => trim($recordId)];
		$refusal = $this->linkRefusal(draft: $draft);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->saveLink(draft: $draft);
	}//end link()

	/**
	 * Why a link may not be written: missing input, or the registry refuses the kind. Null when it may.
	 *
	 * @param array<string, string> $draft The trimmed party, kind, recordType (`<app>:<schema>:<type>`) and recordId.
	 *
	 * @return array<string, mixed>|null `status` plus `error`, or null.
	 */
	private function linkRefusal(array $draft): array|null {
		if ($draft['recordType'] === '' || $draft['recordId'] === '' || $draft['party'] === '') {
			return ['status' => 400, 'error' => 'A record type, a record and a party are required.'];
		}

		$answer = $this->registry->mayLink(recordType: $draft['recordType'], recordId: $draft['recordId'], kind: $draft['kind'], party: $draft['party']);
		if ($answer['allowed'] === false) {
			// 409, not 400: the write is well formed and refused on policy,
			// and the message is meant to be shown to the handler.
			return ['status' => 409, 'error' => $answer['reason']];
		}

		return null;
	}//end linkRefusal()

	/**
	 * Write a party link valid from today.
	 *
	 * @param array<string, string> $draft The trimmed party, kind, recordType and recordId.
	 *
	 * @return array<string, mixed> `status` plus either `partyLink` or `error`.
	 */
	private function saveLink(array $draft): array {
		$link = $draft + ['validFrom' => (new DateTimeImmutable('today'))->format('Y-m-d')];

		$saved = $this->save(object: $link);
		if ($saved['refusal'] !== null) {
			return $saved['refusal'] + ['error' => 'The party link could not be saved.'];
		}

		// The id is what DELETE /api/party-links/{linkId} takes: without it a
		// caller can write a link and never end it.
		return ['status' => 201, 'partyLink' => ['id' => $saved['id']] + $link];
	}//end saveLink()

	/**
	 * End a party link, without deleting the record of it.
	 *
	 * Ending rather than deleting: replacing a single-kind holder is an
	 * explicit act, and who held the kind until when is part of the file.
	 *
	 * @param string $linkId The link's uuid.
	 *
	 * @return array<string, mixed> `status` plus either `partyLink` or `error`.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-kind-declared-single-shall-refuse-a-second-holder-on-one-record-req-pkr-005
	 */
	public function end(string $linkId): array {
		$linkId = trim($linkId);
		if ($linkId === '') {
			return ['status' => 400, 'error' => 'A party link is required.'];
		}

		$data = $this->readLinkData(linkId: $linkId);
		if ($data === null) {
			return ['status' => 404, 'error' => 'That party link could not be read.'];
		}

		$data['validUntil'] = (new DateTimeImmutable('today'))->format('Y-m-d');

		$refusal = $this->write(object: $data, uuid: $linkId);
		if ($refusal !== null) {
			return $refusal + ['error' => 'The party link could not be ended.'];
		}

		return ['status' => 200, 'partyLink' => $data];
	}//end end()

	/**
	 * A party link's data, or null when it cannot be read.
	 *
	 * @param string $linkId The link's uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readLinkData(string $linkId): array|null {
		return $this->readLogged(id: $linkId, failure: 'PartyLinkService: the link could not be read', idKey: 'uuid');
	}//end readLinkData()

	/**
	 * Write every accepted row of a batch, refusing the rest by the same rule.
	 *
	 * @param string $recordType The `<app>:<schema>:<type>` literal.
	 * @param string $recordId The record.
	 * @param array<int, array<string, string>> $rows Each with `party` and `kind`.
	 *
	 * @return array<string, mixed> `status`, the rows that landed and the rows refused.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
	 */
	public function import(string $recordType, string $recordId, array $rows): array {
		$verdict = $this->registry->judgeBatch(
			recordType: trim($recordType),
			recordId: trim($recordId),
			rows: $rows,
		);

		return [
			'status' => 200,
			'linked' => $this->writeAccepted(accepted: $verdict['accepted'], record: ['recordType' => trim($recordType), 'recordId' => trim($recordId)]),
			'refused' => $verdict['refused'],
		];
	}//end import()

	/**
	 * Write a link valid from today for every accepted row; the links that landed.
	 *
	 * @param array<int, array<string, string>> $accepted The accepted rows, each with `party` and `kind`.
	 * @param array<string, string>             $record   The trimmed recordType and recordId.
	 *
	 * @return list<array<string, mixed>> The links written.
	 */
	private function writeAccepted(array $accepted, array $record): array {
		$landed = [];
		foreach ($accepted as $row) {
			$link = ['party' => $row['party'], 'kind' => $row['kind']] + $record + ['validFrom' => (new DateTimeImmutable('today'))->format('Y-m-d')];
			$saved = $this->save(object: $link);
			if ($saved['refusal'] === null) {
				$landed[] = ['id' => $saved['id']] + $link;
			}
		}

		return $landed;
	}//end writeAccepted()

	/**
	 * Save one party link.
	 *
	 * A link that fails its schema is refused with 422 and OpenRegister's
	 * message, which names the field; any other failure is a 500 without an
	 * error, which the caller words.
	 *
	 * @param array<string, mixed> $object The link.
	 * @param string|null $uuid The link's uuid, for an update.
	 *
	 * @return array{status: int, error?: string}|null Null when the write landed.
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
	 */
	private function write(array $object, ?string $uuid = null): ?array {
		return $this->save(object: $object, uuid: $uuid)['refusal'];
	}//end write()

	/**
	 * Save one party link and say which uuid it landed under.
	 *
	 * @param array<string, mixed> $object The link.
	 * @param string|null          $uuid   The link's uuid, for an update.
	 *
	 * @return array{refusal: array{status: int, error?: string}|null, id: string} The refusal (null when the
	 *   write landed) and the saved link's uuid ('' when it did not land).
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-kind-declared-single-shall-refuse-a-second-holder-on-one-record-req-pkr-005
	 */
	private function save(array $object, ?string $uuid = null): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'partyLink_schema', '');
		if ($register === '' || $schema === '') {
			$this->logger->warning('PartyLinkService: the party link surface is not configured');

			return ['refusal' => ['status' => 500], 'id' => ''];
		}

		try {
			$entity = $this->objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuid
				)
			);

			return ['refusal' => null, 'id' => (string)($entity->getUuid() ?? '')];
		} catch (Throwable $e) {
			$this->logger->error(
				'PartyLinkService: the party link could not be saved',
				['exception' => $e->getMessage()]
			);

			return ['refusal' => ((new ValidationRefusal())->forFailure(failure: $e) ?? ['status' => 500]), 'id' => ''];
		}
	}//end save()
}//end class
