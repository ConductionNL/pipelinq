<?php

/**
 * Pipelinq SecretSettingNode.
 *
 * `pipelinq.secret-setting`: puts one secret pipelinq setting on every item,
 * so a later step (a mail) can name it as `{{ field }}`.
 *
 * The engine's own template values are the item and the run's scalars, and
 * its credential store hands a secret to an outbound call, never to a text.
 * A value that must appear IN a message therefore has to be read by a step.
 * This step reads only settings named `flow_secret_<setting>`, so a flow can
 * never reach another pipelinq setting (an API token, a mail password).
 *
 * The value travels on the items from here on, so the steps after this one
 * see it, and so does the run log. Keep the step directly before the step
 * that uses it, and remove the field after that.
 *
 * @category Flow
 * @package  OCA\Pipelinq\Flow
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads one `flow_secret_*` setting of pipelinq onto every item.
 *
 * @psalm-suppress MissingDependency ICallFlowNode is OpenRegister's, loaded at
 *     runtime and suppressed as an undefined class in psalm.xml.
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
 */
class SecretSettingNode implements ICallFlowNode, IFlowNodeConfigKeys {

	/**
	 * The node type, as a shipped flow names it.
	 *
	 * @var string
	 */
	public const NODE_ID = 'pipelinq.secret-setting';

	/**
	 * The prefix every readable setting carries.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'flow_secret_';

	/**
	 * What a setting name and an item field may look like.
	 *
	 * @var string
	 */
	private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,63}$/';

	/**
	 * Characters a message template escapes, which would reach the reader changed.
	 *
	 * @var array<int, string>
	 */
	public const ESCAPED_CHARACTERS = ['&', '<', '>', '"', "'"];

	/**
	 * Constructor.
	 *
	 * @param IL10N         $l10n      Palette strings and refusals.
	 * @param IURLGenerator $urls      Palette icon.
	 * @param IAppConfig    $appConfig Where the secret setting lives.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Read a secret setting');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Put a secret pipelinq setting on each item, so the next step can use it in a message. Only settings named flow_secret_ can be read.'
		);
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->imagePath('pipelinq', 'app-dark.svg');
	}//end getIcon()

	/**
	 * Offered to administrators only: the step hands a secret to whoever writes the flow.
	 *
	 * @param int $scope The Nextcloud workflow scope constant.
	 *
	 * @return bool Whether the node is offered in this scope.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function isAvailableForScope(int $scope): bool {
		return $scope === IManager::SCOPE_ADMIN;
	}//end isAvailableForScope()

	/**
	 * The keys this step reads.
	 *
	 * @return array<int, string> The config keys.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function configKeys(): array {
		return ['setting', 'field'];
	}//end configKeys()

	/**
	 * Both the setting name and the item field are plain names.
	 *
	 * @param array $config The step's authored configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When either is missing or is not a plain name.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function validateConfig(array $config): void {
		foreach ($this->configKeys() as $key) {
			$value = ($config[$key] ?? null);
			if (is_string($value) === false || preg_match(self::NAME_PATTERN, $value) !== 1) {
				throw new UnexpectedValueException(
					$this->l10n->t('"%s" must be a name of letters, digits and underscores that starts with a letter.', [$key])
				);
			}
		}
	}//end validateConfig()

	/**
	 * Put the setting on every item under the configured field.
	 *
	 * An unset setting stops the run: a message without the secret it
	 * promises is worse than no message, and the next run tries again.
	 *
	 * @param FlowNodeCall $call The items, the step config and the run context.
	 *
	 * @return array The items, each carrying the value.
	 *
	 * @throws UnexpectedValueException When the config is invalid.
	 * @throws RuntimeException When the setting is unset or holds an escaped character.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-access-details-come-from-a-secret-setting-on-the-instance
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$this->validateConfig(config: $config);
		if ($call->items === []) {
			return [];
		}

		$value = $this->secret(setting: (string)$config['setting']);
		$field = (string)$config['field'];
		$out   = [];
		foreach ($call->items as $item) {
			$row         = (array)$item;
			$json        = (array)($row['json'] ?? []);
			$json[$field] = $value;
			$row['json'] = $json;
			$out[]       = $row;
		}

		return $out;
	}//end execute()

	/**
	 * The value of `flow_secret_<setting>`, refused when empty or when a template would change it.
	 *
	 * @param string $setting The setting name without its prefix.
	 *
	 * @return string The value.
	 *
	 * @throws RuntimeException When the setting is unset or holds an escaped character.
	 */
	private function secret(string $setting): string {
		$key   = self::KEY_PREFIX.$setting;
		$value = trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		if ($value === '') {
			throw new RuntimeException(
				'The pipelinq setting '.$key.' is not set. Set it with: occ config:app:set pipelinq '.$key.' --sensitive --value=...'
			);
		}

		foreach (self::ESCAPED_CHARACTERS as $character) {
			if (str_contains($value, $character) === true) {
				throw new RuntimeException(
					'The pipelinq setting '.$key.' holds one of & < > " \', which a message would show escaped. Choose a value without them.'
				);
			}
		}

		return $value;
	}//end secret()
}//end class
