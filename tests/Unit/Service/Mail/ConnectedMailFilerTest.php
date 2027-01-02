<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Mail;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Pipelinq\Service\Mail\ConnectedMailFiler;
use OCA\Pipelinq\Service\Mail\ConnectedMailReader;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A mail connected to a ticket or lead is filed on it: the message as .eml and every attachment.
 */
#[CoversClass(\OCA\Pipelinq\Service\Mail\ConnectedMailFiler::class)]
#[CoversClass(\OCA\Pipelinq\Service\Mail\ConnectedMailReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\Ticket\TicketUploads::class)]
class ConnectedMailFilerTest extends TestCase {

	/**
	 * An object with mail links, as OpenRegister's entity carries them.
	 *
	 * @param array<int, mixed>|null $links The links.
	 *
	 * @return object
	 */
	private static function withLinks(?array $links): object {
		return new class($links) {
			/**
			 * @param array<int, mixed>|null $links The links.
			 */
			public function __construct(private readonly ?array $links) {
			}

			/**
			 * @return array<int, mixed>|null
			 */
			public function getMail(): ?array {
				return $this->links;
			}
		};
	}//end withLinks()

	/**
	 * A FileService stand-in that records what is added.
	 *
	 * @param array<int, string> $existing Names already on the record.
	 *
	 * @return object
	 */
	private static function files(array $existing = []): object {
		return new class($existing) {
			/** @var array<int, array<string, mixed>> */
			public array $added = [];

			/**
			 * @param array<int, string> $existing Names already on the record.
			 */
			public function __construct(private readonly array $existing) {
			}

			/**
			 * @param string $objectId The record.
			 *
			 * @return array<int, object>
			 */
			public function getFiles(string $objectId): array {
				return array_map(
					static fn (string $name): object => new class($name) {
						public function __construct(private readonly string $name) {
						}

						public function getName(): string {
							return $this->name;
						}
					},
					$this->existing
				);
			}

			/**
			 * @param FileTarget $target The object.
			 * @param FileUpload $upload The file.
			 *
			 * @return object
			 */
			public function addFile(FileTarget $target, FileUpload $upload): object {
				$args = ['objectEntity' => $target->object, 'registerId' => $target->registerId, 'fileName' => $upload->fileName, 'content' => $upload->content, 'share' => $upload->share, 'tags' => $upload->tags];
				$this->added[] = $args;
				return new \stdClass();
			}
		};
	}//end files()

	/**
	 * A filer whose reader answers with the given message.
	 *
	 * @param array<string, mixed>|null $message The message the reader returns.
	 * @param object                    $files   The FileService stand-in.
	 * @param array<int, mixed>         $calls   Records the reader's arguments.
	 *
	 * @return ConnectedMailFiler
	 */
	private function filer(?array $message, object $files, array &$calls = []): ConnectedMailFiler {
		$reader = $this->createMock(ConnectedMailReader::class);
		$reader->method('read')->willReturnCallback(function (string $userId, int $accountId, int $messageId) use ($message, &$calls): ?array {
			$calls[] = [$userId, $accountId, $messageId];
			return $message;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($files);

		return new ConnectedMailFiler(reader: $reader, container: $container);
	}//end filer()

	/**
	 * Only the links a save added count; repeats, non-scalars and an absent list do not.
	 *
	 * @return void
	 */
	public function testAddedLinksAreTheNewOnes(): void {
		$this->assertSame(['1/3'], ConnectedMailFiler::addedLinks(old: null, new: self::withLinks(links: ['1/3'])));
		$this->assertSame(['1/4'], ConnectedMailFiler::addedLinks(old: self::withLinks(links: ['1/3']), new: self::withLinks(links: ['1/3', '1/4', '1/4', ['x']])));
		$this->assertSame([], ConnectedMailFiler::addedLinks(old: self::withLinks(links: ['1/3']), new: self::withLinks(links: ['1/3'])));
		$this->assertSame([], ConnectedMailFiler::addedLinks(old: null, new: self::withLinks(links: null)));
		$this->assertSame([], ConnectedMailFiler::addedLinks(old: null, new: new \stdClass()));
	}//end testAddedLinksAreTheNewOnes()

	/**
	 * A link names an account and a message; anything else is not a Mail link.
	 *
	 * @return void
	 */
	public function testParseLink(): void {
		$this->assertSame([1, 3], ConnectedMailFiler::parseLink(link: '1/3'));
		$this->assertSame([12, 345], ConnectedMailFiler::parseLink(link: ' 12/345 '));
		$this->assertNull(ConnectedMailFiler::parseLink(link: '3'));
		$this->assertNull(ConnectedMailFiler::parseLink(link: '../1/3'));
		$this->assertNull(ConnectedMailFiler::parseLink(link: 'a/b'));
	}//end testParseLink()

	/**
	 * The message is named after its subject, made safe, or after its id.
	 *
	 * @return void
	 */
	public function testEmlName(): void {
		$this->assertSame('Vraag over mijn factuur.eml', ConnectedMailFiler::emlName(subject: 'Vraag over mijn factuur', messageId: 3));
		$this->assertSame('Re vraag antwoord.eml', ConnectedMailFiler::emlName(subject: 'Re: vraag / antwoord?', messageId: 3));
		$this->assertSame('mail-3.eml', ConnectedMailFiler::emlName(subject: '  ', messageId: 3));
		$this->assertSame(124, mb_strlen(ConnectedMailFiler::emlName(subject: str_repeat('a', 300), messageId: 3)));
	}//end testEmlName()

	/**
	 * The .eml first, then every attachment, read as the person who connected it.
	 *
	 * @return void
	 */
	public function testFilesTheMessageAndItsAttachments(): void {
		$files   = self::files();
		$calls   = [];
		$message = [
			'subject' => 'Vraag over mijn factuur',
			'source' => "Subject: Vraag over mijn factuur\r\nDate: Tue, 22 Dec 2026 10:08:00 +0100\r\n\r\nbody",
			'attachments' => [['name' => 'factuur-2026-114.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF']],
		];

		$outcome = $this->filer(message: $message, files: $files, calls: $calls)->file(objectId: 'u-1', register: '27', link: '1/3', userId: 'anna');

		$this->assertSame(
			[
				'filed'   => true,
				'reason'  => '',
				'files'   => ['Vraag over mijn factuur.eml', 'factuur-2026-114.pdf'],
				'subject' => 'Vraag over mijn factuur',
				'sentAt'  => '2026-12-22T09:08:00+00:00',
			],
			$outcome
		);
		$this->assertSame([['anna', 1, 3]], $calls);
		$this->assertSame('u-1', $files->added[0]['objectEntity']);
		$this->assertSame('27', $files->added[0]['registerId']);
		$this->assertSame($message['source'], $files->added[0]['content']);
		$this->assertSame('%PDF', $files->added[1]['content']);
	}//end testFilesTheMessageAndItsAttachments()

	/**
	 * A name already on the record gets a number, and a nameless attachment a name.
	 *
	 * @return void
	 */
	public function testNamesDoNotCollide(): void {
		$files   = self::files(existing: ['Vraag.eml']);
		$message = ['subject' => 'Vraag', 'source' => 'x', 'attachments' => [['name' => '', 'mimeType' => '', 'content' => 'y']]];

		$outcome = $this->filer(message: $message, files: $files)->file(objectId: 'u-1', register: '27', link: '1/3', userId: 'anna');

		$this->assertSame(['Vraag (2).eml', 'attachment-1'], $outcome['files']);
	}//end testNamesDoNotCollide()

	/**
	 * Two attachments with one name are both kept, and each file is stored
	 * under the name the outcome reports, unshared and untagged.
	 *
	 * @return void
	 */
	public function testEachFileIsStoredUnderItsFreeName(): void {
		$files   = self::files();
		$message = [
			'subject' => 'Offerte',
			'source' => 'x',
			'attachments' => [
				['name' => 'bijlage.pdf', 'mimeType' => 'application/pdf', 'content' => 'a'],
				['name' => 'bijlage.pdf', 'mimeType' => 'application/pdf', 'content' => 'b'],
			],
		];

		$outcome = $this->filer(message: $message, files: $files)->file(objectId: 'u-1', register: '27', link: '1/3', userId: 'anna');

		$this->assertSame(['Offerte.eml', 'bijlage.pdf', 'bijlage (2).pdf'], $outcome['files']);
		$this->assertSame($outcome['files'], array_column($files->added, 'fileName'));
		$this->assertSame(['x', 'a', 'b'], array_column($files->added, 'content'));
		$this->assertSame([false, false, false], array_column($files->added, 'share'));
		$this->assertSame([[], [], []], array_column($files->added, 'tags'));
	}//end testEachFileIsStoredUnderItsFreeName()

	/**
	 * Nothing is filed for a link that is not Mail's, or a mail the person cannot read.
	 *
	 * @return void
	 */
	public function testFilesNothingItCannotRead(): void {
		$files = self::files();

		$this->assertFalse($this->filer(message: null, files: $files)->file(objectId: 'u-1', register: '27', link: 'nope', userId: 'anna')['filed']);
		$this->assertFalse($this->filer(message: null, files: $files)->file(objectId: 'u-1', register: '27', link: '1/3', userId: 'anna')['filed']);
		$this->assertSame([], $files->added);
	}//end testFilesNothingItCannotRead()

	/**
	 * The subject is read from the raw headers, encoded words decoded.
	 *
	 * @return void
	 */
	public function testSubjectFromTheSource(): void {
		$this->assertSame('Vraag over mijn factuur', ConnectedMailReader::subject(source: "From: a@b.nl\r\nSubject: Vraag over mijn factuur\r\n\r\nSubject: not this"));
		$this->assertSame('Café', ConnectedMailReader::subject(source: "Subject: =?UTF-8?B?Q2Fmw6k=?=\r\n\r\nbody"));
		$this->assertSame('', ConnectedMailReader::subject(source: "From: a@b.nl\r\n\r\nbody"));
	}//end testSubjectFromTheSource()

	/**
	 * Attachments become name, type and content; empty ones are left out.
	 *
	 * @return void
	 */
	public function testAttachmentsAsFiles(): void {
		$attachment = new class {
			public function getName(): string {
				return 'a.pdf';
			}

			public function getType(): string {
				return 'application/pdf';
			}

			public function getContent(): string {
				return '%PDF';
			}
		};
		$empty      = new class {
			public function getContent(): string {
				return '';
			}
		};

		$this->assertSame([['name' => 'a.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF']], ConnectedMailReader::attachments(found: [$attachment, $empty, 'x']));
		$this->assertSame([], ConnectedMailReader::attachments(found: null));
	}//end testAttachmentsAsFiles()
}//end class
