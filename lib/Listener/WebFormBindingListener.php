<?php

/**
 * Refuses to save a published website form that its destination would refuse.
 *
 * Decision 179: a form is checked against its destination when it is made,
 * not first when a visitor submits it. Decision 181, Q9: refused from the
 * first release. The check runs on OpenRegister's creating and updating
 * events for the webForm schema, so it holds for every way a form is saved:
 * the admin screen, the objects API, an import.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stops the save of a webForm with findings.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */
class WebFormBindingListener implements IEventListener {
	/**
	 * The finding when the check itself failed: the form cannot be published until it can be checked.
	 */
	private const CHECK_FAILED = [
		'property' => '',
		'code' => 'check-failed',
		'message' => 'The form could not be checked against its destination, so it cannot be published now.',
	];


	/**
	 * Constructor.
	 *
	 * The binding check (with the form finder, OpenRegister's object service
	 * and the Forms reader behind it) is resolved from the container only for
	 * a webForm: this listener runs on every object create and update of every
	 * app, and building that graph for the rest is work nobody asked for.
	 *
	 * @param IAppConfig         $appConfig The webForm schema id.
	 * @param ContainerInterface $container Resolves the binding check on first use.
	 * @param LoggerInterface    $logger    Logger.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Check a webForm that is being created or updated; refuse the save on any finding.
	 *
	 * A check that cannot run (OpenRegister's validator missing) refuses too:
	 * a published form nobody could check is the defect this listener exists
	 * to prevent, so it fails closed.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->judge(entity: $event->getObject(), event: $event);
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->judge(entity: $event->getNewObject(), event: $event);
		}

	}//end handle()

	/**
	 * Check one webForm about to be saved; refuse the save on any finding.
	 *
	 * @param ObjectEntity                            $entity The object as it will be saved.
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event, to read modified data from and to refuse.
	 *
	 * @return void
	 */
	private function judge(ObjectEntity $entity, ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, WebFormFinder::SCHEMA_KEY, '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return;
		}

		$form = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$form['id'] = (string)$entity->getUuid();

		$findings = $this->findingsFor(form: $form);
		if ($findings === []) {
			return;
		}

		$this->refuse(event: $event, findings: $findings);
	}//end judge()

	/**
	 * What would stop a submit of this form from creating a valid object; one finding when the check itself fails.
	 *
	 * @param array<string, mixed> $form The form as it will be saved.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function findingsFor(array $form): array {
		try {
			return $this->container->get(WebFormBindingCheckInterface::class)->findings(form: $form);
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: a website form could not be checked against its destination.', ['exception' => $e]);
			return [self::CHECK_FAILED];
		}
	}//end findingsFor()

	/**
	 * Refuse the save with the findings, and stop the other listeners.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event    The save.
	 * @param array<int, array<string, mixed>>        $findings The findings, at least one.
	 *
	 * @return void
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $findings): void {
		$event->setErrors(
			[
				'message' => 'This form cannot be published: a submit could never create a valid object. ' . (string)($findings[0]['message'] ?? ''),
				'findings' => $findings,
			]
		);
		$event->stopPropagation();
	}//end refuse()
}//end class
