<?php

/**
 * Tests for the empty and refused answers of the lead Related summary.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Controller\LeadRelatedSummaryController;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Lead\LeadRelatedSummary;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * `GET /api/leads/{id}/related-summary` through the real summary: nothing to
 * say gives empty fields, and a caller who may not read the lead gets none.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-related-card-names-earlier-deals-and-hours
 */
class LeadRelatedSummaryNothingToSayTest extends TestCase {

	/**
	 * The object service: the lead, its client's leads, no time entries.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * The controller over the real summary for a caller who may or may not read the lead.
	 *
	 * @param bool $mayAccess Whether the policy lets the caller read the lead.
	 *
	 * @return LeadRelatedSummaryController The controller.
	 */
	private function controller(bool $mayAccess): LeadRelatedSummaryController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count): string => str_replace(
				search: '%n',
				replace: (string)$count,
				subject: match ($count) {
					1 => $one,
					default => $many,
				}
			)
		);

		$entity = new ObjectEntity();
		$entity->setUuid('l1');
		$entity->setObject(['id' => 'l1', 'client' => 'c1', 'assignee' => 'someone', 'status' => 'open']);
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->objects->method('find')->willReturn($entity);
		// The client's leads: the lead itself and another one still open, so no closed deal.
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => match ($config['filters']['schema']) {
				'lead_schema' => [['id' => 'l1', 'status' => 'open'], ['id' => 'l2', 'status' => 'open']],
				default => [],
			}
		);

		return new LeadRelatedSummaryController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			policy: $this->createConfiguredMock(originalClassName: ObjectOwnerAccessPolicy::class, configuration: ['mayAccess' => $mayAccess]),
			appConfig: $config,
			objectService: $this->objects,
			summary: new LeadRelatedSummary(appConfig: $config, l10n: $l10n, objectService: $this->objects, registerResolver: new RegisterResolverService(appConfig: $config)),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end controller()

	/**
	 * A client without other closed deals and a lead without hours: both fields empty.
	 *
	 * @return void
	 */
	public function testNoEarlierDealsAndNoHoursAnswerEmptyFields(): void {
		$response = $this->controller(mayAccess: true)->show(id: 'l1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['earlier' => '', 'hours' => ''], actual: $response->getData());
	}//end testNoEarlierDealsAndNoHoursAnswerEmptyFields()

	/**
	 * A caller who may not read the lead gets 403 and no summary is built.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotReadTheLeadGetsNoAnswer(): void {
		$controller = $this->controller(mayAccess: false);
		$this->objects->expects($this->never())->method('findAll');

		$response = $controller->show(id: 'l1');

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertArrayNotHasKey(key: 'earlier', array: $response->getData());
		$this->assertArrayNotHasKey(key: 'hours', array: $response->getData());
	}//end testACallerWhoMayNotReadTheLeadGetsNoAnswer()
}//end class
