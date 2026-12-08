<?php

/**
 * Tests for ClientCustomFieldController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ClientCustomFieldController;
use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The routes answer the service's result or its refusal.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
final class ClientCustomFieldControllerTest extends TestCase {

	/**
	 * A controller over a service and request parameters.
	 *
	 * @param ClientCustomFieldServiceInterface $service The service.
	 * @param array<string, mixed>              $params  The request parameters.
	 *
	 * @return ClientCustomFieldController
	 */
	private function controller(ClientCustomFieldServiceInterface $service, array $params = []): ClientCustomFieldController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key) => ($params[$key] ?? null));
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ClientCustomFieldController(request: $request, fields: $service, userSession: $session);
	}//end controller()

	/**
	 * The list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testIndexAnswersTheFields(): void {
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->method('fields')->willReturn([['key' => 'a', 'label' => 'A', 'type' => 'date']]);

		$response = $this->controller(service: $service)->index();

		$this->assertSame(expected: ['fields' => [['key' => 'a', 'label' => 'A', 'type' => 'date']]], actual: $response->getData());
	}//end testIndexAnswersTheFields()

	/**
	 * Create passes the four parameters and answers 201.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testCreatePassesTheFieldAndAnswers201(): void {
		$params = ['label' => 'Niveau', 'type' => 'choice', 'maxLength' => null, 'options' => 'A, B'];
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->expects($this->once())->method('add')->with($params)->willReturn(['key' => 'niveau']);

		$response = $this->controller(service: $service, params: $params)->create();

		$this->assertSame(expected: 201, actual: $response->getStatus());
		$this->assertSame(expected: ['key' => 'niveau'], actual: $response->getData());
	}//end testCreatePassesTheFieldAndAnswers201()

	/**
	 * A refusal answers with its status and reason.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testARefusalAnswersItsStatus(): void {
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->method('update')->willThrowException(new ClientCustomFieldException(message: 'This field does not exist.', httpStatus: 404));

		$response = $this->controller(service: $service)->update(key: 'nope');

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'This field does not exist.'], actual: $response->getData());
	}//end testARefusalAnswersItsStatus()

	/**
	 * Usage answers the count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testUsageAnswersTheCount(): void {
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->method('usage')->with('oudId')->willReturn(30);

		$response = $this->controller(service: $service)->usage(key: 'oudId');

		$this->assertSame(expected: ['key' => 'oudId', 'count' => 30], actual: $response->getData());
	}//end testUsageAnswersTheCount()

	/**
	 * Delete runs as the signed-in administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testDestroyRunsAsTheAdministrator(): void {
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->expects($this->once())->method('remove')->with('oudId', 'admin')->willReturn(['key' => 'oudId', 'purge' => 'queued']);

		$response = $this->controller(service: $service)->destroy(key: 'oudId');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['key' => 'oudId', 'purge' => 'queued'], actual: $response->getData());
	}//end testDestroyRunsAsTheAdministrator()
}//end class
