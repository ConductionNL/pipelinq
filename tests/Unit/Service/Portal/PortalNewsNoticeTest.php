<?php

/**
 * Tests for PortalNewsNotice and the news command.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Command\PortalNewsCommand;
use OCA\Pipelinq\Kernel\Contracts\PortalContributionInterface;
use OCA\Pipelinq\Service\Portal\PortalNewsNotice;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * News reaches the client's portal inbox under the news rule key.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
 */
class PortalNewsNoticeTest extends TestCase {

	/**
	 * What OpenRegister was asked to save, as [object, register, schema].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $saved = [];

	/**
	 * A notice over a recording object service.
	 *
	 * @param bool $fails Whether the save throws.
	 *
	 * @return PortalNewsNotice
	 */
	private function notice(bool $fails = false): PortalNewsNotice {
		$objects = $this->createMock(ObjectServiceInterface::class);
		// A system operation would withhold the creation event portaliq mails from.
		$objects->expects($this->never())->method('runAsSystem');
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use ($fails): ObjectEntity {
				if ($fails === true) {
					throw new RuntimeException('down');
				}

				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				return new ObjectEntity();
			}
		);

		return new PortalNewsNotice(objectService: $objects, logger: $this->createMock(LoggerInterface::class));
	}//end notice()

	/**
	 * The news message lands in portaliq's inbox with the news rule key.
	 *
	 * @return void
	 */
	public function testNewsIsAPortalMessageWithTheNewsRuleKey(): void {
		$this->assertTrue($this->notice()->tell(subjectRef: 'subject-1', title: 'Subsidie voor warmtepompen', text: 'Vanaf januari ...', organisation: 'zuidwaard'));

		$this->assertCount(1, $this->saved);
		[$message, $register, $schema] = $this->saved[0];
		$this->assertSame(['portaliq', 'portalMessage'], [$register, $schema]);
		$this->assertSame('subject-1', $message['subjectRef']);
		$this->assertSame('Subsidie voor warmtepompen', $message['subject']);
		$this->assertSame('pipelinq.news', $message['ruleKey']);
		$this->assertFalse($message['read']);
		// Without it portaliq's tenant-scoped inbox never lists the message.
		$this->assertSame('zuidwaard', $message['organisation']);
	}//end testNewsIsAPortalMessageWithTheNewsRuleKey()

	/**
	 * Without a resident or a title nothing is written; a failing save is false.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutAResidentOrTitleAndAFailureIsFalse(): void {
		$this->assertFalse($this->notice()->tell(subjectRef: ' ', title: 'Nieuws', text: '', organisation: 'zuidwaard'));
		$this->assertFalse($this->notice()->tell(subjectRef: 'subject-1', title: '', text: '', organisation: 'zuidwaard'));
		$this->assertFalse($this->notice()->tell(subjectRef: 'subject-1', title: 'Nieuws', text: '', organisation: ' '));
		$this->assertSame([], $this->saved);
		$this->assertFalse($this->notice(fails: true)->tell(subjectRef: 'subject-1', title: 'Nieuws', text: '', organisation: 'zuidwaard'));
	}//end testNothingIsWrittenWithoutAResidentOrTitleAndAFailureIsFalse()

	/**
	 * The command writes one message per resident and needs a title.
	 *
	 * @return void
	 */
	public function testTheCommandSendsToEachResident(): void {
		$tester = new CommandTester(new PortalNewsCommand(notice: $this->notice()));

		$this->assertSame(1, $tester->execute(['subjectRef' => ['subject-1'], '--organisation' => 'zuidwaard']));
		$this->assertSame(1, $tester->execute(['subjectRef' => ['subject-1'], '--title' => 'Nieuws']));
		$this->assertSame([], $this->saved);

		$this->assertSame(0, $tester->execute(['subjectRef' => ['subject-1', 'subject-2'], '--organisation' => 'zuidwaard', '--title' => 'Nieuws', '--text' => 'Tekst']));
		$this->assertCount(2, $this->saved);
		$this->assertStringContainsString('sent subject-2', $tester->getDisplay());
		$this->assertSame('zuidwaard', $this->saved[1][0]['organisation']);
	}//end testTheCommandSendsToEachResident()

	/**
	 * The customer contribution declares the news rule, so portaliq offers the opt-in.
	 *
	 * @return void
	 */
	public function testTheCustomerContributionDeclaresNews(): void {
		$this->assertSame('pipelinq.news', PortalContributionInterface::RULE_NEWS);
	}//end testTheCustomerContributionDeclaresNews()
}//end class
