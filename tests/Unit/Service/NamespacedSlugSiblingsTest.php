<?php

/**
 * Pins the siblings of a namespaced slug to their own spelling.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SettingsLoadService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * `message` became `channelMessage`; a prefix match would also have taken
 * `messageTemplate` and `messageSendBudget`, which no other app claims.
 */
final class NamespacedSlugSiblingsTest extends TestCase {

	/**
	 * The object-type map still lists both siblings under their own slug.
	 *
	 * @return void
	 */
	public function testTheSiblingSlugsAreStillInTheObjectTypeMap(): void {
		$slugs = (new ReflectionClass(SettingsLoadService::class))->getReflectionConstant('SCHEMA_SLUGS');
		$this->assertNotFalse($slugs);
		$list = $slugs->getValue();

		$this->assertContains('messageTemplate', $list);
		$this->assertContains('messageSendBudget', $list);
		$this->assertContains('channelMessage', $list);
		$this->assertNotContains('channelMessageTemplate', $list);
		$this->assertNotContains('channelMessageSendBudget', $list);
		$this->assertNotContains('message', $list);

	}//end testTheSiblingSlugsAreStillInTheObjectTypeMap()

	/**
	 * Neither sibling is pinned to a renamed config key, so each keeps `<slug>_schema`.
	 *
	 * @return void
	 */
	public function testTheSiblingsKeepTheirDefaultConfigKey(): void {
		$keys = SettingsLoadService::SCHEMA_CONFIG_KEYS;

		$this->assertArrayNotHasKey('messageTemplate', $keys);
		$this->assertArrayNotHasKey('messageSendBudget', $keys);

	}//end testTheSiblingsKeepTheirDefaultConfigKey()

	/**
	 * The shipped register fragment declares both siblings under their own slug.
	 *
	 * @return void
	 */
	public function testTheShippedFragmentDeclaresTheSiblingsUnderTheirOwnSlug(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/80-whatsapp-sms-channel.json');
		$this->assertIsString($raw);
		$schemas = json_decode($raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas'];

		$this->assertArrayHasKey('messageTemplate', $schemas);
		$this->assertArrayHasKey('messageSendBudget', $schemas);
		$this->assertArrayHasKey('channelMessage', $schemas);
		$this->assertArrayNotHasKey('message', $schemas);

	}//end testTheShippedFragmentDeclaresTheSiblingsUnderTheirOwnSlug()
}//end class
