<?php

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Activity;

use OCA\Pipelinq\Activity\ProviderSubjectHandler;
use OCP\Activity\IEvent;
use PHPUnit\Framework\TestCase;

class ProviderSubjectHandlerTest extends TestCase {
	public function testApplySubjectTextSetsSimpleSubject(): void {
		$handler = new ProviderSubjectHandler();
		$event = $this->createMock(IEvent::class);
		$event->method('getSubject')->willReturn('lead_created');
		$event->method('getLink')->willReturn('');
		$event->expects($this->once())->method('setParsedSubject');
		$event->expects($this->once())->method('setRichSubject');
		$l = new class {
			public function t(string $text, array $params = []): string {
				return vsprintf($text, $params);
			}
		};
		$handler->applySubjectText($event, $l, ['title' => 'Test Deal']);
	}

	/**
	 * A sent and an accepted quote name the quote and the lead it is for.
	 *
	 * @return void
	 */
	public function testQuoteSubjectsNameTheQuoteAndItsLead(): void {
		$l = new class {
			public function t(string $text, array $params = []): string {
				return vsprintf($text, $params);
			}
		};
		$expected = [
			'quote_sent'     => ['Quote Q-12 sent for Uitbreiding', 'Quote {title} sent for Uitbreiding'],
			'quote_accepted' => ['Quote Q-12 accepted for Uitbreiding', 'Quote {title} accepted for Uitbreiding'],
		];
		foreach ($expected as $subject => [$parsed, $rich]) {
			$event = $this->createMock(IEvent::class);
			$event->method('getSubject')->willReturn($subject);
			$event->method('getObjectId')->willReturn(12);
			$event->expects($this->once())->method('setParsedSubject')->with($parsed);
			$event->expects($this->once())->method('setRichSubject')->with(
				$rich,
				['title' => ['type' => 'highlight', 'id' => '12', 'name' => 'Q-12']]
			);
			(new ProviderSubjectHandler())->applySubjectText($event, $l, ['title' => 'Q-12', 'leadTitle' => 'Uitbreiding']);
		}
	}
}
