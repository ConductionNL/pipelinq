<?php

/**
 * Moves the shipped contact and partner website forms from a ticket to a lead.
 *
 * Ruben, 18 December 2026: the contact and partner forms land as leads, the
 * support form stays a ticket. An installation already has the three forms as
 * they shipped (all three create a ticket). A form is moved only while it still
 * equals those shipped ticket defaults; a form an admin changed in any way is
 * never touched.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\WebForm;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\WebFormFinderInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Updates the untouched shipped forms to create leads.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */
class WebFormLeadDefaults {

	/**
	 * The keys of the forms that now create a lead.
	 *
	 * @var array<int, string>
	 */
	public const LEAD_KEYS = ['website-contact', 'website-partner'];

	/**
	 * The shipped ticket mapping: form field to ticket property.
	 *
	 * @var array<string, string>
	 */
	private const TICKET_FIELDS = [
		'title' => 'title',
		'message' => 'description',
		'contactName' => 'reporterName',
		'contactEmail' => 'reporterEmail',
		'contactPhone' => 'reporterPhone',
		'organisation' => 'reporterOrganisation',
		'pageUrl' => 'sourceUrl',
	];

	/**
	 * The lead mapping a moved form gets: form field to lead property.
	 *
	 * @var array<string, string>
	 */
	private const LEAD_FIELDS = [
		'title' => 'title',
		'message' => 'description',
		'contactName' => 'submitterName',
		'contactEmail' => 'submitterEmail',
		'contactPhone' => 'submitterPhone',
		'organisation' => 'submitterOrganisation',
	];

	/**
	 * Constructor.
	 *
	 * @param WebFormFinderInterface      $finder    Finds the published form for a key.
	 * @param ContainerInterface $container Reaches OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    PSR logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly WebFormFinderInterface $finder,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {

	}//end __construct()

	/**
	 * Move every untouched shipped contact and partner form to a lead.
	 *
	 * @return array{moved: int, skipped: int, failed: int} What happened to the forms.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function run(): array {
		$counts = ['moved' => 0, 'skipped' => 0, 'failed' => 0];
		foreach (self::LEAD_KEYS as $key) {
			try {
				$form = $this->finder->publishedByKey(key: $key);
			} catch (Throwable $e) {
				$this->logger->info('WebFormLeadDefaults: the website forms could not be read', ['exception' => $e->getMessage()]);
				$counts['failed']++;
				continue;
			}

			if ($form === null || $this->isShippedTicketDefault(form: $form, key: $key) === false) {
				$counts['skipped']++;
				continue;
			}

			$outcome = $this->save(form: $this->asLead(form: $form, key: $key));
			$counts[$outcome]++;
		}

		return $counts;

	}//end run()

	/**
	 * Whether a form still equals the ticket form that shipped for its key.
	 *
	 * @param array<string, mixed> $form The form body.
	 * @param string               $key  The form's key.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function isShippedTicketDefault(array $form, string $key): bool {
		if ($this->targetsPipelinqTicket(form: $form) === false || $this->hasWrites(form: $form) === true) {
			return false;
		}

		return $this->matchesShippedMapping(form: $form, key: $key);
	}//end isShippedTicketDefault()

	/**
	 * Whether the form's destination is the pipelinq ticket schema.
	 *
	 * @param array<string, mixed> $form The form body.
	 *
	 * @return bool
	 */
	private function targetsPipelinqTicket(array $form): bool {
		return (string)($form['destination']['schema'] ?? '') === 'ticket'
			&& (string)($form['destination']['register'] ?? '') === 'pipelinq';
	}//end targetsPipelinqTicket()

	/**
	 * Whether the form declares extra writes.
	 *
	 * @param array<string, mixed> $form The form body.
	 *
	 * @return bool
	 */
	private function hasWrites(array $form): bool {
		return is_array($form['writes'] ?? null) === true && $form['writes'] !== [];
	}//end hasWrites()

	/**
	 * Whether the form's mapping, fallbacks and requirements are the shipped ones.
	 *
	 * @param array<string, mixed> $form The form body.
	 * @param string               $key  The form's key.
	 *
	 * @return bool
	 */
	private function matchesShippedMapping(array $form, string $key): bool {
		$fixed = ['ticketType' => 'request', 'channel' => 'website', 'status' => 'new', 'source' => $key];

		// Key order of a stored map is not part of what an admin changed, so maps compare with `==`.
		return $this->fieldMap(form: $form) == self::TICKET_FIELDS
			&& ($form['mapping']['fixed'] ?? null) == $fixed
			&& ($form['fieldFallbacks'] ?? null) === ['title' => ['organisation', 'contactName', 'contactEmail']]
			&& ($form['requireAnyOf'] ?? null) === ['message', 'contactEmail'];
	}//end matchesShippedMapping()

	/**
	 * The form with its destination and mapping of a lead; everything else stays.
	 *
	 * @param array<string, mixed> $form The form body.
	 * @param string               $key  The form's key.
	 *
	 * @return array<string, mixed> The form.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function asLead(array $form, string $key): array {
		$fields = [];
		foreach ((array)($form['mapping']['fields'] ?? []) as $field) {
			$name = (string)($field['field'] ?? '');
			if (isset(self::LEAD_FIELDS[$name]) === true) {
				$field['property'] = self::LEAD_FIELDS[$name];
				$fields[] = $field;
			}
		}

		$form['destination'] = ['register' => 'pipelinq', 'schema' => 'lead'];
		$form['mapping'] = ['fields' => $fields, 'fixed' => ['status' => 'open', 'source' => $key]];

		return $form;

	}//end asLead()

	/**
	 * The form's field to property map, or null when the mapping is not a plain list.
	 *
	 * @param array<string, mixed> $form The form body.
	 *
	 * @return array<string, string>|null
	 */
	private function fieldMap(array $form): ?array {
		$map = [];
		foreach ((array)($form['mapping']['fields'] ?? []) as $field) {
			if (is_array($field) === false) {
				return null;
			}

			$map[(string)($field['field'] ?? '')] = (string)($field['property'] ?? '');
		}

		return $map;

	}//end fieldMap()

	/**
	 * Save a form.
	 *
	 * @param array<string, mixed> $form The form body with its `id`.
	 *
	 * @return 'moved'|'failed' What happened.
	 */
	private function save(array $form): string {
		$id = (string)($form['id'] ?? '');
		unset($form['id'], $form['uuid'], $form['@self']);
		try {
			$this->container->get('OCA\OpenRegister\Service\ObjectService')->saveObject(
				object: $form,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
						register: $this->registerResolver->resolve(),
						schema: $this->finder->schemaId()
					),
					uuid: $id
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('WebFormLeadDefaults: a website form could not be moved to a lead', ['form' => $id, 'exception' => $e->getMessage()]);
			return 'failed';
		}

		return 'moved';

	}//end save()
}//end class
