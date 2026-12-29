<?php

/**
 * The contact and partner website forms create leads; support stays a ticket.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\LeadPipelineDefault;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\WebForm\LeadFormWrites;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormLeadDefaults;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;

class WebFormLeadFormsTest extends TestCase {

	/**
	 * The shipped seed objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seeds(): array {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/register.d/26-web-form.json'), true);
		$byKey = [];
		foreach ($fragment['components']['objects'] as $object) {
			$byKey[$object['key']] = $object;
		}

		return $byKey;
	}//end seeds()

	/**
	 * The ticket form that shipped before the change.
	 *
	 * @return array<string, mixed>
	 */
	private function oldTicketForm(): array {
		$form = json_decode((string)file_get_contents(__DIR__ . '/Fixtures/shipped-ticket-contact-form.json'), true);
		$form['id'] = 'form-1';

		return $form;
	}//end oldTicketForm()

	/**
	 * A defaults service over a finder answering `$form` and an ObjectService recording saves.
	 *
	 * @param array<string, mixed>|null $form  The form every key finds.
	 * @param array<int, mixed>         $saves Collects the saves.
	 *
	 * @return WebFormLeadDefaults
	 */
	private function defaults(?array $form, array &$saves): WebFormLeadDefaults {
		$finder = $this->createMock(WebFormFinder::class);
		// Every key finds the same form, with the source its key ships.
		$finder->method('publishedByKey')->willReturnCallback(
			static function (string $key) use ($form): ?array {
				if ($form !== null && ($form['mapping']['fixed']['source'] ?? '') === 'website-contact') {
					$form['mapping']['fixed']['source'] = $key;
				}

				return $form;
			}
		);
		$finder->method('schemaId')->willReturn('40');
		$objects = new class ($saves) {

			/**
			 * @param array<int, mixed> $saves Collects the saves.
			 */
			public function __construct(private array &$saves) {
			}//end __construct()

			/**
			 * @param array<string, mixed> $object The object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->saves[] = ['object' => $object, 'uuid' => $options->uuid, 'schema' => $options->target->schema];

				return new ObjectEntity();
			}//end saveObject()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('20');

		return new WebFormLeadDefaults($finder, $container, $this->createMock(LoggerInterface::class), registerResolver: new RegisterResolverService(appConfig: $config));
	}//end defaults()

	/**
	 * Contact and partner ship as lead forms with the visitor on the submitter properties; support stays a ticket.
	 */
	public function testShippedFormsCreateLeadsExceptSupport(): void {
		$seeds = $this->seeds();
		foreach (WebFormLeadDefaults::LEAD_KEYS as $key) {
			$this->assertSame('lead', $seeds[$key]['destination']['schema']);
			$this->assertSame(
				['title', 'description', 'submitterName', 'submitterEmail', 'submitterPhone', 'submitterOrganisation'],
				array_column($seeds[$key]['mapping']['fields'], 'property')
			);
			$this->assertSame(['status' => 'open', 'source' => $key], $seeds[$key]['mapping']['fixed']);
			$this->assertArrayNotHasKey('pipeline', $seeds[$key]['mapping']['fixed'], 'The default pipeline is found at submit time.');
		}

		$this->assertSame('ticket', $seeds['website-support']['destination']['schema']);
		$this->assertSame('reporterEmail', $seeds['website-support']['mapping']['fields'][3]['property']);
	}//end testShippedFormsCreateLeadsExceptSupport()

	/**
	 * The repair step produces exactly what the shipped lead form says.
	 */
	public function testMovedFormEqualsTheShippedLeadForm(): void {
		$saves = [];
		$moved = $this->defaults(form: null, saves: $saves)->asLead(form: $this->oldTicketForm(), key: 'website-contact');
		$seed = $this->seeds()['website-contact'];

		$this->assertSame($seed['destination'], $moved['destination']);
		$this->assertEquals($seed['mapping'], $moved['mapping']);
		$this->assertSame($seed['fieldFallbacks'], $moved['fieldFallbacks']);
		$this->assertSame($seed['requireAnyOf'], $moved['requireAnyOf']);
	}//end testMovedFormEqualsTheShippedLeadForm()

	/**
	 * An untouched shipped ticket form is moved to a lead, once.
	 */
	public function testAnUntouchedShippedFormIsMoved(): void {
		$saves = [];
		$result = $this->defaults(form: $this->oldTicketForm(), saves: $saves)->run();

		$this->assertSame(['moved' => 2, 'skipped' => 0, 'failed' => 0], $result);
		$this->assertCount(2, $saves);
		$this->assertSame('form-1', $saves[0]['uuid']);
		$this->assertSame('lead', $saves[0]['object']['destination']['schema']);
		$this->assertArrayNotHasKey('id', $saves[0]['object']);
	}//end testAnUntouchedShippedFormIsMoved()

	/**
	 * A customised form is never touched, whatever was changed.
	 *
	 * @return array<string, array{0: callable}>
	 */
	public static function customisations(): array {
		return [
			'another fixed value' => [static function (array $form): array {
				$form['mapping']['fixed']['priority'] = 'high';
				return $form;
			}],
			'another status' => [static function (array $form): array {
				$form['mapping']['fixed']['status'] = 'triage';
				return $form;
			}],
			'a field removed' => [static function (array $form): array {
				array_pop($form['mapping']['fields']);
				return $form;
			}],
			'a field remapped' => [static function (array $form): array {
				$form['mapping']['fields'][1]['property'] = 'customerMessage';
				return $form;
			}],
			'another fallback' => [static function (array $form): array {
				$form['fieldFallbacks']['title'] = ['contactEmail'];
				return $form;
			}],
			'another requirement' => [static function (array $form): array {
				$form['requireAnyOf'] = ['message'];
				return $form;
			}],
			'another destination' => [static function (array $form): array {
				$form['destination']['schema'] = 'contact';
				return $form;
			}],
			'several writes' => [static function (array $form): array {
				$form['writes'] = [['schema' => 'ticket']];
				return $form;
			}],
		];
	}//end customisations()

	#[DataProvider('customisations')]
	public function testACustomisedFormIsLeftAlone(callable $customise): void {
		$saves = [];
		$result = $this->defaults(form: $customise($this->oldTicketForm()), saves: $saves)->run();

		$this->assertSame(['moved' => 0, 'skipped' => 2, 'failed' => 0], $result);
		$this->assertSame([], $saves);
	}//end testACustomisedFormIsLeftAlone()

	/**
	 * A form already on a lead (the new default) is skipped, so a second run changes nothing.
	 */
	public function testARepeatRunChangesNothing(): void {
		$saves = [];
		$lead = $this->seeds()['website-contact'];
		$lead['id'] = 'form-1';
		$result = $this->defaults(form: $lead, saves: $saves)->run();

		$this->assertSame(['moved' => 0, 'skipped' => 2, 'failed' => 0], $result);
		$this->assertSame([], $saves);
	}//end testARepeatRunChangesNothing()

	/**
	 * A form key nobody published is skipped.
	 */
	public function testAnUnpublishedFormIsSkipped(): void {
		$saves = [];
		$this->assertSame(['moved' => 0, 'skipped' => 2, 'failed' => 0], $this->defaults(form: null, saves: $saves)->run());
	}//end testAnUnpublishedFormIsSkipped()

	/**
	 * A lead write gets the default lead pipeline when the form fixes none.
	 */
	public function testALeadWriteGetsTheDefaultPipeline(): void {
		$pipelines = $this->createMock(LeadPipelineDefault::class);
		$pipelines->method('pipelineId')->willReturn('pipe-1');
		$writes = (new LeadFormWrites($pipelines))->prepared(
			writes: [['schema' => 'lead', 'mapping' => ['fields' => [], 'fixed' => ['source' => 'website-contact']]]]
		);

		$this->assertSame(['source' => 'website-contact', 'pipeline' => 'pipe-1'], $writes[0]['mapping']['fixed']);
	}//end testALeadWriteGetsTheDefaultPipeline()

	/**
	 * A pipeline the form fixes wins, a ticket write is untouched, and no default leaves the write as it is.
	 */
	public function testFixedPipelineWinsAndOtherWritesAreUntouched(): void {
		$pipelines = $this->createMock(LeadPipelineDefault::class);
		$pipelines->method('pipelineId')->willReturn('pipe-1');
		$fixed = [['schema' => 'lead', 'mapping' => ['fixed' => ['pipeline' => 'pipe-9']]]];
		$ticket = [['schema' => 'ticket', 'mapping' => ['fixed' => ['channel' => 'website']]]];

		$this->assertSame($fixed, (new LeadFormWrites($pipelines))->prepared(writes: $fixed));
		$this->assertSame($ticket, (new LeadFormWrites($pipelines))->prepared(writes: $ticket));

		$none = $this->createMock(LeadPipelineDefault::class);
		$none->method('pipelineId')->willReturn('');
		$bare = [['schema' => 'lead', 'mapping' => ['fixed' => ['source' => 'x']]]];
		$this->assertSame($bare, (new LeadFormWrites($none))->prepared(writes: $bare));
		$this->assertSame($bare, (new LeadFormWrites(null))->prepared(writes: $bare));
	}//end testFixedPipelineWinsAndOtherWritesAreUntouched()

	/**
	 * A lead write without any mapping still gets the pipeline fixed.
	 */
	public function testALeadWriteWithoutMappingGetsAPipeline(): void {
		$pipelines = $this->createMock(LeadPipelineDefault::class);
		$pipelines->method('pipelineId')->willReturn('pipe-1');
		$writes = (new LeadFormWrites($pipelines))->prepared(writes: [['schema' => 'lead']]);

		$this->assertSame(['pipeline' => 'pipe-1'], $writes[0]['mapping']['fixed']);
	}//end testALeadWriteWithoutMappingGetsAPipeline()
}//end class
