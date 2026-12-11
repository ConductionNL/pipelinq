<?php

/**
 * Unit tests for EstimationScaleAdmin.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\EstimationScaleAdmin;
use OCA\Pipelinq\Service\ProgrammeEstimationService;
use OCA\Pipelinq\Service\ProgrammePortfolioService;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The Schattingsschalen section's reads and writes.
 */
class EstimationScaleAdminTest extends TestCase {
	/**
	 * The portfolio double.
	 *
	 * @var ProgrammePortfolioService&MockObject
	 */
	private ProgrammePortfolioService&MockObject $portfolio;

	/**
	 * The service under test.
	 *
	 * @var EstimationScaleAdmin
	 */
	private EstimationScaleAdmin $admin;

	/**
	 * Wire the service over a mocked portfolio and the real activation rule.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->portfolio = $this->createMock(originalClassName: ProgrammePortfolioService::class);
		$estimation = new ProgrammeEstimationService(
			portfolio: $this->portfolio,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$this->admin = new EstimationScaleAdmin(portfolio: $this->portfolio, estimation: $estimation);
	}//end setUp()

	/**
	 * The board's three sets: Fibonacci on and T-shirt off for projects, hours on for tasks.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function boardSets(): array {
		return [
			[
				'id'     => 'tsh',
				'name'   => 'T-shirt',
				'scope'  => 'Projecten',
				'points' => [['label' => 'S', 'weight' => 1], ['label' => 'M', 'weight' => 2]],
				'active' => false,
			],
			[
				'@self'  => ['id' => 'fib'],
				'name'   => 'Fibonacci',
				'scope'  => 'Projecten',
				'points' => [['label' => '1', 'weight' => 1], ['label' => '2', 'weight' => 2]],
				'active' => true,
			],
			['uuid' => 'hrs', 'name' => 'Uren', 'scope' => 'Taken', 'points' => [['label' => '1', 'weight' => 1]], 'active' => true],
		];
	}//end boardSets()

	/**
	 * The list reads every set, sorted by scope then name, ids from any of the three places.
	 *
	 * @return void
	 */
	public function testTheListIsSortedByScopeThenName(): void {
		$this->portfolio->method('read')->with('estimationScale_schema', [])->willReturn($this->boardSets());

		$list = $this->admin->list();

		$this->assertSame(expected: ['fib', 'tsh', 'hrs'], actual: array_column($list, 'id'));
		$this->assertSame(expected: [true, false, true], actual: array_column($list, 'active'));
		$this->assertSame(expected: ['label' => 'S', 'weight' => 1.0], actual: $list[1]['points'][0]);
	}//end testTheListIsSortedByScopeThenName()

	/**
	 * Switching T-shirt on while Fibonacci is on for projects is refused, naming Fibonacci, and nothing is written.
	 *
	 * @return void
	 */
	public function testASecondActiveSetInOneScopeIsRefused(): void {
		$this->portfolio->method('read')->willReturn($this->boardSets());
		$this->portfolio->expects($this->never())->method('write');

		$answer = $this->admin->setActive(id: 'tsh', active: true);

		$this->assertSame(expected: 409, actual: $answer['status']);
		$this->assertSame(expected: 'Fibonacci', actual: $answer['blocking']);
	}//end testASecondActiveSetInOneScopeIsRefused()

	/**
	 * Switching Fibonacci off writes it inactive under its own id, without the id in the body.
	 *
	 * @return void
	 */
	public function testSwitchingASetOffWritesItInactive(): void {
		$this->portfolio->method('read')->willReturn($this->boardSets());
		$this->portfolio->expects($this->once())->method('write')
			->with(
				'estimationScale_schema',
				$this->callback(
					callback: static fn (array $object): bool => $object['active'] === false
						&& isset($object['id']) === false
						&& $object['name'] === 'Fibonacci'
				),
				'fib'
			)
			->willReturn(true);

		$this->assertSame(expected: ['status' => 200], actual: $this->admin->setActive(id: 'fib', active: false));
	}//end testSwitchingASetOffWritesItInactive()

	/**
	 * With nothing on in its scope, a set switches on.
	 *
	 * @return void
	 */
	public function testASetSwitchesOnWhenItsScopeHasNone(): void {
		$sets = $this->boardSets();
		$sets[1]['active'] = false;
		$this->portfolio->method('read')->willReturn($sets);
		$this->portfolio->expects($this->once())->method('write')
			->with('estimationScale_schema', $this->callback(callback: static fn (array $object): bool => $object['active'] === true), 'tsh')
			->willReturn(true);

		$this->assertSame(expected: ['status' => 200], actual: $this->admin->setActive(id: 'tsh', active: true));
	}//end testASetSwitchesOnWhenItsScopeHasNone()

	/**
	 * An unknown id answers 404.
	 *
	 * @return void
	 */
	public function testAnUnknownSetIsNotFound(): void {
		$this->portfolio->method('read')->willReturn($this->boardSets());

		$this->assertSame(expected: 404, actual: $this->admin->setActive(id: 'nope', active: true)['status']);
	}//end testAnUnknownSetIsNotFound()

	/**
	 * A new set is written switched off, its points parsed from the comma list.
	 *
	 * @return void
	 */
	public function testANewSetStartsOff(): void {
		$this->portfolio->expects($this->once())->method('write')
			->with(
				'estimationScale_schema',
				[
					'name'   => 'T-shirt',
					'scope'  => 'Projecten',
					'points' => [['label' => 'S', 'weight' => 1.0], ['label' => 'M', 'weight' => 2.0], ['label' => 'XL', 'weight' => 3.0]],
					'active' => false,
				]
			)
			->willReturn(true);

		$this->assertSame(expected: ['status' => 201], actual: $this->admin->create(name: ' T-shirt ', scope: 'Projecten', values: 'S, M,, XL'));
	}//end testANewSetStartsOff()

	/**
	 * A set without a name, scope or value is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnIncompleteSetIsRefused(): void {
		$this->portfolio->expects($this->never())->method('write');

		$this->assertSame(expected: 400, actual: $this->admin->create(name: 'Leeg', scope: 'Taken', values: ' , ')['status']);
		$this->assertSame(expected: 400, actual: $this->admin->create(name: '', scope: 'Taken', values: '1')['status']);
		$this->assertSame(expected: 400, actual: $this->admin->create(name: 'Uren', scope: ' ', values: '1')['status']);
	}//end testAnIncompleteSetIsRefused()

	/**
	 * A failed write answers 500.
	 *
	 * @return void
	 */
	public function testAFailedWriteSaysSo(): void {
		$this->portfolio->method('write')->willReturn(false);

		$this->assertSame(expected: 500, actual: $this->admin->create(name: 'Uren', scope: 'Taken', values: '1, 2')['status']);
	}//end testAFailedWriteSaysSo()

	/**
	 * Numeric labels weigh their number (decimal comma too); others their position.
	 *
	 * @return void
	 */
	public function testNumericLabelsWeighTheirNumber(): void {
		$this->assertSame(
			expected: [['label' => '1', 'weight' => 1.0], ['label' => '13', 'weight' => 13.0], ['label' => '0.5', 'weight' => 0.5]],
			actual: $this->admin->pointsFrom(values: '1, 13, 0.5')
		);
		$this->assertSame(expected: [], actual: $this->admin->pointsFrom(values: ''));
	}//end testNumericLabelsWeighTheirNumber()

	/**
	 * A failed write answers 500; a blank id is not found without reading further.
	 *
	 * @return void
	 */
	public function testAFailedWriteOrABlankIdIsSaid(): void {
		$this->portfolio->method('read')->willReturn($this->boardSets());
		$this->portfolio->expects($this->once())->method('write')->willReturn(false);

		$this->assertSame(
			expected: ['status' => 500, 'error' => 'The set could not be saved.'],
			actual: $this->admin->setActive(id: 'fib', active: false)
		);
		$this->assertSame(expected: 404, actual: $this->admin->setActive(id: '  ', active: false)['status']);
	}//end testAFailedWriteOrABlankIdIsSaid()

	/**
	 * A set without a scope cannot be switched on, and no other set is named as blocking it.
	 *
	 * @return void
	 */
	public function testASetWithoutAScopeIsRefusedWithoutABlockingSet(): void {
		$sets = $this->boardSets();
		$sets[] = ['id' => 'loose', 'name' => 'Los', 'scope' => '', 'points' => [['label' => '1', 'weight' => 1]], 'active' => false];
		$this->portfolio->method('read')->willReturn($sets);
		$this->portfolio->expects($this->never())->method('write');

		$answer = $this->admin->setActive(id: 'loose', active: true);

		$this->assertSame(expected: ['status' => 409, 'error' => 'A scale needs a scope.', 'blocking' => ''], actual: $answer);
	}//end testASetWithoutAScopeIsRefusedWithoutABlockingSet()
}//end class
