<?php

/**
 * The assistant that answers a website chat first: hermiq's public chat, when it is there.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebChat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/web-chat-and-handover/spec.md#requirement-the-assistant-answers-first-when-switched-on-req-wch-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\WebChat;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves hermiq's public chat entry point lazily, the way RelevanceScorer
 * resolves its provider (design D4): pipelinq calls no model itself. With
 * hermiq absent, the entry point missing, or the channel's assistant off,
 * there is no assistant and the chat goes to a person.
 *
 * @spec openspec/specs/web-chat-and-handover/spec.md#requirement-the-assistant-answers-first-when-switched-on-req-wch-003
 */
class ChatAssistant {

	/**
	 * hermiq's entry point for sibling apps (hermiq change delivery-public-web-chat, D2).
	 *
	 * @var string
	 */
	public const ENTRY_POINT = 'OCA\Hermiq\PublicChat\PublicChatEntryPoint';

	/**
	 * The scope of content the assistant may answer from: what OpenRegister serves anonymously.
	 *
	 * @var string
	 */
	public const SOURCE_SCOPE = 'public';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The container hermiq's entry point is resolved from.
	 * @param LoggerInterface    $logger    Where a failed answer is logged.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this channel's chats are answered by the assistant first.
	 *
	 * @param array<string, mixed> $channel The web chat channel.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-4.1
	 */
	public function answersFor(array $channel): bool {
		return ($channel['assistantEnabled'] ?? false) === true && $this->entryPoint() !== null;
	}//end answersFor()

	/**
	 * The channel key hermiq registers this channel under.
	 *
	 * @param string $channelId The web chat channel's id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-4.1
	 */
	public function channelKey(string $channelId): string {
		return 'app:pipelinq:' . $channelId;
	}//end channelKey()

	/**
	 * Ask the assistant; null when there is no assistant or it could not answer.
	 *
	 * @param string $channelId The web chat channel's id.
	 * @param string $question  The visitor's message.
	 * @param string $locale    The visitor's language.
	 * @param string $token     The assistant's conversation token of this chat, '' for a first question.
	 *
	 * @return array{answer: string, sources: list<array{title: string, url: string}>, token: string, disclosure: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-requests-web-chat-and-bot/tasks.md#task-4.1
	 */
	public function ask(string $channelId, string $question, string $locale, string $token): ?array {
		$entryPoint = $this->entryPoint();
		if ($entryPoint === null) {
			return null;
		}

		$reply = $this->askEntryPoint(
			entryPoint: $entryPoint,
			asked: ['channelId' => $channelId, 'question' => $question, 'locale' => $locale, 'token' => $token]
		);
		if ($reply === null) {
			return null;
		}

		return $this->normalise(reply: $reply, token: $token);
	}//end ask()

	/**
	 * Put the question to the entry point; null when it throws, which sends the chat to a person.
	 *
	 * @param object                                                                   $entryPoint The assistant's entry point.
	 * @param array{channelId: string, question: string, locale: string, token: string} $asked      The web chat channel's id, the visitor's message
	 *                                                                                              and language, and the assistant's conversation token.
	 *
	 * @return mixed The entry point's reply, null when it threw.
	 */
	private function askEntryPoint(object $entryPoint, array $asked): mixed {
		try {
			return $entryPoint->ask(
				channelKey: $this->channelKey(channelId: $asked['channelId']),
				question: $asked['question'],
				locale: $asked['locale'],
				sourceScope: self::SOURCE_SCOPE,
				conversationToken: $asked['token'],
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq web chat: the assistant did not answer; the chat goes to a person', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end askEntryPoint()

	/**
	 * hermiq's reply as this chat keeps it; null when it holds no answer.
	 *
	 * @param mixed  $reply The entry point's reply, an array or an object with public fields.
	 * @param string $token The token the question was asked under.
	 *
	 * @return array{answer: string, sources: list<array{title: string, url: string}>, token: string, disclosure: string}|null
	 */
	private function normalise(mixed $reply, string $token): ?array {
		$reply = $this->fieldsOf(value: $reply);
		if ($reply === null) {
			return null;
		}

		$answer = $this->textOf(fields: $reply, key: 'answer');
		if ($answer === '') {
			return null;
		}

		return $this->replyOf(fields: $reply, answer: $answer, token: $token);
	}//end normalise()

	/**
	 * The reply as this chat keeps it, under the conversation token hermiq returned or else the asked one.
	 *
	 * @param array<mixed> $fields The reply's fields.
	 * @param string       $answer The answer.
	 * @param string       $token  The token the question was asked under.
	 *
	 * @return array{answer: string, sources: list<array{title: string, url: string}>, token: string, disclosure: string}
	 */
	private function replyOf(array $fields, string $answer, string $token): array {
		$newToken = $this->textOf(fields: $fields, key: 'conversationToken');
		if ($newToken === '') {
			$newToken = $token;
		}

		return [
			'answer'     => $answer,
			'sources'    => $this->sources(raw: ($fields['sources'] ?? [])),
			'token'      => $newToken,
			'disclosure' => $this->textOf(fields: $fields, key: 'disclosure'),
		];
	}//end replyOf()

	/**
	 * A field as trimmed text; empty when it is absent.
	 *
	 * @param array<mixed> $fields The fields.
	 * @param string       $key    The field name.
	 *
	 * @return string
	 */
	private function textOf(array $fields, string $key): string {
		return trim((string)($fields[$key] ?? ''));
	}//end textOf()

	/**
	 * The fields of an array or of an object with public fields; null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>|null
	 */
	private function fieldsOf(mixed $value): ?array {
		if (is_object($value) === true) {
			$value = get_object_vars($value);
		}

		if (is_array($value) === false) {
			return null;
		}

		return $value;
	}//end fieldsOf()

	/**
	 * The sources of an answer, each with a title and a link; entries without a link are left out.
	 *
	 * @param mixed $raw The sources hermiq gave.
	 *
	 * @return list<array{title: string, url: string}>
	 */
	private function sources(mixed $raw): array {
		if (is_array($raw) === false) {
			return [];
		}

		$sources = [];
		foreach ($raw as $source) {
			$entry = $this->sourceOf(source: $source);
			if ($entry !== null) {
				$sources[] = $entry;
			}
		}

		return $sources;
	}//end sources()

	/**
	 * One source with a title and a link; null when it has no http(s) link.
	 *
	 * @param mixed $source The source as hermiq gave it.
	 *
	 * @return array{title: string, url: string}|null
	 */
	private function sourceOf(mixed $source): ?array {
		$fields = $this->fieldsOf(value: $source);
		if ($fields === null) {
			return null;
		}

		$url = trim((string)($fields['url'] ?? ''));
		if (preg_match('#^https?://#i', $url) !== 1) {
			return null;
		}

		$title = trim((string)($fields['title'] ?? ''));
		if ($title === '') {
			$title = $url;
		}

		return ['title' => $title, 'url' => $url];
	}//end sourceOf()

	/**
	 * hermiq's entry point, or null when hermiq is absent or does not offer it.
	 *
	 * @return object|null
	 */
	private function entryPoint(): ?object {
		try {
			$entryPoint = $this->container->get(self::ENTRY_POINT);
		} catch (Throwable) {
			return null;
		}

		if (is_object($entryPoint) === false || method_exists($entryPoint, 'ask') === false) {
			return null;
		}

		return $entryPoint;
	}//end entryPoint()
}//end class
