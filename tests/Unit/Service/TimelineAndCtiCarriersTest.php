<?php

/**
 * The value carriers of the activity timeline, the CTI calls, the ZGW roles and the lifecycle groups.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/activity-timeline/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Lifecycle\ConfiguredGroup;
use OCA\Pipelinq\Service\ActivityPage;
use OCA\Pipelinq\Service\Cti\CallAgent;
use OCA\Pipelinq\Service\Cti\CallRecording;
use OCA\Pipelinq\Service\Cti\CtiWebhookDelivery;
use OCA\Pipelinq\Service\DateBounds;
use OCA\Pipelinq\Service\TimelineEntity;
use OCA\Pipelinq\Service\TimelineFilter;
use OCA\Pipelinq\Service\TimelineRun;
use OCA\Pipelinq\Service\TimelineSource;
use OCA\Pipelinq\Service\Zgw\RolAssignment;
use OCA\Pipelinq\Service\Zgw\RolType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with, and defaults hold.
 */
#[CoversClass(\OCA\Pipelinq\Lifecycle\ConfiguredGroup::class)]
#[CoversClass(\OCA\Pipelinq\Service\ActivityPage::class)]
#[CoversClass(\OCA\Pipelinq\Service\Cti\CallAgent::class)]
#[CoversClass(\OCA\Pipelinq\Service\Cti\CallRecording::class)]
#[CoversClass(\OCA\Pipelinq\Service\Cti\CtiWebhookDelivery::class)]
#[CoversClass(\OCA\Pipelinq\Service\DateBounds::class)]
#[CoversClass(\OCA\Pipelinq\Service\TimelineEntity::class)]
#[CoversClass(\OCA\Pipelinq\Service\TimelineFilter::class)]
#[CoversClass(\OCA\Pipelinq\Service\TimelineRun::class)]
#[CoversClass(\OCA\Pipelinq\Service\TimelineSource::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\RolAssignment::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\RolType::class)]
class TimelineAndCtiCarriersTest extends TestCase {
	/**
	 * A timeline run keeps its entity and its filter with the bounds.
	 *
	 * @return void
	 */
	public function testTimelineRunKeepsEntityAndFilter(): void {
		$entity = new TimelineEntity(entityType: 'client', entityId: 'c-1');
		$bounds = new DateBounds(from: '2026-01-01', to: null);
		$filter = new TimelineFilter(types: ['call', 'note'], bounds: $bounds);
		$run    = new TimelineRun(entity: $entity, filter: $filter);

		$this->assertSame(expected: $entity, actual: $run->entity);
		$this->assertSame(expected: 'client', actual: $run->entity->entityType);
		$this->assertSame(expected: 'c-1', actual: $run->entity->entityId);
		$this->assertSame(expected: ['call', 'note'], actual: $run->filter->types);
		$this->assertSame(expected: '2026-01-01', actual: $run->filter->bounds->from);
		$this->assertNull(actual: $run->filter->bounds->to);
	}

	/**
	 * A filter without a type list means every type.
	 *
	 * @return void
	 */
	public function testTimelineFilterAllowsNoTypeList(): void {
		$filter = new TimelineFilter(types: null, bounds: new DateBounds(from: null, to: null));

		$this->assertNull(actual: $filter->types);
		$this->assertNull(actual: $filter->bounds->from);
	}

	/**
	 * A timeline source keeps its type and the objects it iterates.
	 *
	 * @return void
	 */
	public function testTimelineSourceKeepsTypeAndObjects(): void {
		$source = new TimelineSource(sourceType: 'task', objects: [['id' => 1], ['id' => 2]]);

		$this->assertSame(expected: 'task', actual: $source->sourceType);
		$this->assertCount(expectedCount: 2, haystack: $source->objects);
	}

	/**
	 * An activity page keeps its page number and limit.
	 *
	 * @return void
	 */
	public function testActivityPageKeepsPageAndLimit(): void {
		$page = new ActivityPage(page: 3, limit: 25);

		$this->assertSame(expected: 3, actual: $page->page);
		$this->assertSame(expected: 25, actual: $page->limit);
	}

	/**
	 * The CTI carriers keep the agent, the recording and the webhook delivery.
	 *
	 * @return void
	 */
	public function testCtiCarriersKeepTheirValues(): void {
		$agent     = new CallAgent(userId: 'anna', extension: '204');
		$recording = new CallRecording(recordingUrl: 'https://cti.example/r/1', expiresAt: '2026-12-31T00:00:00Z');
		$delivery  = new CtiWebhookDelivery(platform: 'twilio', payload: ['CallSid' => 'CA1']);

		$this->assertSame(expected: 'anna', actual: $agent->userId);
		$this->assertSame(expected: '204', actual: $agent->extension);
		$this->assertSame(expected: 'https://cti.example/r/1', actual: $recording->recordingUrl);
		$this->assertSame(expected: '2026-12-31T00:00:00Z', actual: $recording->expiresAt);
		$this->assertSame(expected: 'twilio', actual: $delivery->platform);
		$this->assertSame(expected: ['CallSid' => 'CA1'], actual: $delivery->payload);
	}

	/**
	 * A role type is an initiator unless said otherwise, and an assignment keeps it.
	 *
	 * @return void
	 */
	public function testRolTypeDefaultsToInitiatorAndAssignmentKeepsIt(): void {
		$default  = new RolType(url: 'https://ztc.example/roltypen/1');
		$explicit = new RolType(url: 'https://ztc.example/roltypen/2', toelichting: 'Belanghebbende');
		$contact  = ['name' => 'Anna'];
		$assigned = new RolAssignment(contact: $contact, roltype: $explicit);

		$this->assertSame(expected: 'Initiator', actual: $default->toelichting);
		$this->assertSame(expected: 'Belanghebbende', actual: $assigned->roltype->toelichting);
		$this->assertSame(expected: $contact, actual: $assigned->contact);
	}

	/**
	 * A configured group falls back to an empty default.
	 *
	 * @return void
	 */
	public function testConfiguredGroupDefaultsToEmpty(): void {
		$plain  = new ConfiguredGroup(key: 'approvers');
		$filled = new ConfiguredGroup(key: 'approvers', default: 'admin');

		$this->assertSame(expected: 'approvers', actual: $plain->key);
		$this->assertSame(expected: '', actual: $plain->default);
		$this->assertSame(expected: 'admin', actual: $filled->default);
	}
}
