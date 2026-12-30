<?php

/**
 * Unit tests for TemplateRenderer — Mustache variable substitution,
 * XHTML strict validation, subject truncation, deep-link construction.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-TEMPLATE-013
 * @spec openspec/specs/berichtenbox/spec.md#REQ-DEEPLINK-014
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for TemplateRenderer.
 */
#[CoversClass(\OCA\Pipelinq\Service\TemplateRenderer::class)]
class TemplateRendererTest extends TestCase {
	/**
	 * Build the renderer.
	 *
	 * @return TemplateRenderer
	 */
	private function buildRenderer(): TemplateRenderer {
		return new TemplateRenderer($this->createMock(LoggerInterface::class));
	}//end buildRenderer()

	/**
	 * Variables are substituted in subject + body.
	 *
	 * @return void
	 */
	public function testBasicVariableSubstitution(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'subject' => 'Uw paspoort is gereed - zaak {{caseId}}',
			'body' => '<p>Status: <strong>{{status}}</strong> bij {{gemeente}}.</p>',
		];
		$vars = [
			'caseId' => 'Z-2026-0042',
			'status' => 'handled',
			'gemeente' => 'Amsterdam',
		];

		$rendered = $renderer->render($tpl, $vars);
		$this->assertSame('Uw paspoort is gereed - zaak Z-2026-0042', $rendered['subject']);
		$this->assertStringContainsString('handled', $rendered['body']);
		$this->assertStringContainsString('Amsterdam', $rendered['body']);
	}//end testBasicVariableSubstitution()

	/**
	 * Subject is truncated to 200 chars per BBK 1.7.
	 *
	 * @return void
	 */
	public function testSubjectTruncation(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'subject' => str_repeat('A', 250),
			'body' => '<p>x</p>',
		];
		$rendered = $renderer->render($tpl, []);
		$this->assertSame(200, mb_strlen($rendered['subject']));
	}//end testSubjectTruncation()

	/**
	 * Missing variables substitute as empty string.
	 *
	 * @return void
	 */
	public function testMissingVariablesAreEmpty(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'subject' => 'X-{{missing}}-Y',
			'body' => '<p>{{missing}}</p>',
		];
		$rendered = $renderer->render($tpl, []);
		$this->assertSame('X--Y', $rendered['subject']);
	}//end testMissingVariablesAreEmpty()

	/**
	 * Double-brace substitution HTML-escapes; triple-brace preserves raw.
	 *
	 * @return void
	 */
	public function testEscapeRules(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'subject' => 'safe',
			'body' => '<p>{{x}}</p><p>{{{x}}}</p>',
		];
		$rendered = $renderer->render($tpl, ['x' => '<b>bold</b>']);
		$this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $rendered['body']);
		$this->assertStringContainsString('<p><b>bold</b></p>', $rendered['body']);
	}//end testEscapeRules()

	/**
	 * Invalid XHTML body throws.
	 *
	 * @return void
	 */
	public function testInvalidXhtmlRejected(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'subject' => 'x',
			// <br> (not <br/>) is invalid XHTML strict.
			'body' => '<p>broken <br></p>',
		];
		$this->expectException(\RuntimeException::class);
		$renderer->render($tpl, []);
	}//end testInvalidXhtmlRejected()

	/**
	 * Deep-link URL is constructed from deepLinkBase + query params.
	 *
	 * @return void
	 */
	public function testBuildDeepLink(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'requiresDeepLink' => true,
			'deepLinkBase' => 'https://burgerportaal.gemeente.nl/zaak',
			'subject' => 'x',
			'body' => '<p>x</p>',
		];
		$vars = [
			'caseId' => 'Z-2026-0042',
			'status' => 'handled',
			'messageId' => 'msg-uuid-1',
		];

		$rendered = $renderer->render($tpl, $vars);
		$this->assertNotNull($rendered['deepLink']);
		$this->assertStringContainsString('zaakId=Z-2026-0042', $rendered['deepLink']);
		$this->assertStringContainsString('ref=msg-uuid-1', $rendered['deepLink']);
	}//end testBuildDeepLink()

	/**
	 * No deepLinkBase → null deepLink + log warning.
	 *
	 * @return void
	 */
	public function testMissingDeepLinkBaseReturnsNull(): void {
		$renderer = $this->buildRenderer();
		$tpl = [
			'requiresDeepLink' => true,
			'deepLinkBase' => '',
			'subject' => 'x',
			'body' => '<p>x</p>',
		];
		$rendered = $renderer->render($tpl, ['caseId' => 'Z-1']);
		$this->assertNull($rendered['deepLink']);
	}//end testMissingDeepLinkBaseReturnsNull()

	/**
	 * `{{preferredName}}` is the preferred name, and the full name without one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/clients-preferred-name/specs/client-preferred-name/spec.md#requirement-the-preferred-name-is-used-where-a-person-is-addressed-req-cpn-002
	 */
	public function testPreferredNameFallsBackToTheFullName(): void {
		$renderer = $this->buildRenderer();
		$tpl = ['subject' => 'Uw aanvraag', 'body' => '<p>Beste {{preferredName}},</p>'];

		$with = $renderer->render($tpl, ['preferredName' => 'Jan', 'name' => 'Johannes Jansen']);
		$without = $renderer->render($tpl, ['name' => 'Johannes Jansen']);
		$blank = $renderer->render($tpl, ['preferredName' => '  ', 'fullName' => 'Johanna de Wit', 'name' => 'ignored']);
		$unknown = $renderer->render($tpl, []);

		$this->assertSame('<p>Beste Jan,</p>', $with['body']);
		$this->assertSame('<p>Beste Johannes Jansen,</p>', $without['body']);
		$this->assertSame('<p>Beste Johanna de Wit,</p>', $blank['body']);
		$this->assertSame('<p>Beste ,</p>', $unknown['body']);
	}//end testPreferredNameFallsBackToTheFullName()

	/**
	 * A personalised greeting uses the preferred name (REQ-MMT-002 "Personalised greeting").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-002
	 */
	public function testPersonalisedGreetingUsesThePreferredName(): void {
		$rendered = $this->buildRenderer()->render(
			['subject' => 'Hello {{preferredName}}', 'body' => '<p>Dear {{preferredName}},</p>'],
			['preferredName' => 'Anna', 'fullName' => 'Anna de Vries']
		);

		$this->assertSame('Hello Anna', $rendered['subject']);
		$this->assertSame('<p>Dear Anna,</p>', $rendered['body']);
	}//end testPersonalisedGreetingUsesThePreferredName()

	/**
	 * A value with markup renders as text in `{{variable}}` and as markup in
	 * `{{{variable}}}` (REQ-MMT-002 "A value with markup").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-002
	 */
	public function testMarkupInAValueIsEscapedUnlessTripleBraced(): void {
		$renderer = $this->buildRenderer();
		$variables = ['organisation' => '<b>Acme</b>'];

		$escaped = $renderer->render(['subject' => 's', 'body' => '<p>{{organisation}}</p>'], $variables);
		$raw = $renderer->render(['subject' => 's', 'body' => '<p>{{{organisation}}}</p>'], $variables);
		$spaced = $renderer->render(['subject' => 's', 'body' => '<p>{{ organisation }}</p>'], $variables);

		$this->assertSame('<p>&lt;b&gt;Acme&lt;/b&gt;</p>', $escaped['body']);
		$this->assertSame('<p><b>Acme</b></p>', $raw['body']);
		$this->assertSame($escaped['body'], $spaced['body']);
	}//end testMarkupInAValueIsEscapedUnlessTripleBraced()

	/**
	 * A used variable without a value renders empty, in both brace forms.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-002
	 */
	public function testAVariableWithoutAValueRendersEmpty(): void {
		$rendered = $this->buildRenderer()->render(
			['subject' => 'News for {{city}}', 'body' => '<p>[{{city}}][{{{city}}}]</p>'],
			['name' => 'Anna']
		);

		$this->assertSame('News for ', $rendered['subject']);
		$this->assertSame('<p>[][]</p>', $rendered['body']);
	}//end testAVariableWithoutAValueRendersEmpty()

	/**
	 * A deepLinkBase that already carries a query string is extended with `&`, not a second `?`.
	 *
	 * @return void
	 */
	public function testDeepLinkBaseWithQueryIsExtendedWithAmpersand(): void {
		$rendered = $this->buildRenderer()->render(
			[
				'requiresDeepLink' => true,
				'deepLinkBase' => 'https://burgerportaal.gemeente.nl/zaak?lang=nl',
				'subject' => 'x',
				'body' => '<p>x</p>',
			],
			['caseId' => 'Z-1', 'status' => 'open', 'messageId' => 'm-1']
		);

		$this->assertSame(
			'https://burgerportaal.gemeente.nl/zaak?lang=nl&zaakId=Z-1&status=open&ref=m-1',
			$rendered['deepLink']
		);
	}//end testDeepLinkBaseWithQueryIsExtendedWithAmpersand()

	/**
	 * When the substitution regex fails (PCRE limit), the source is kept rather than emptied.
	 *
	 * @return void
	 */
	public function testARegexFailureKeepsTheSourceText(): void {
		$jit       = ini_get('pcre.jit');
		$backtrack = ini_get('pcre.backtrack_limit');
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1');
		try {
			$rendered = $this->buildRenderer()->render(
				['subject' => 'Zaak {{{   caseId }} {{ caseId }}', 'body' => '<p>x</p>'],
				['caseId' => 'Z-1']
			);
		} finally {
			ini_set('pcre.jit', (string)$jit);
			ini_set('pcre.backtrack_limit', (string)$backtrack);
		}

		$this->assertSame('Zaak {{{   caseId }} {{ caseId }}', $rendered['subject']);
		$this->assertSame('<p>x</p>', $rendered['body']);
	}//end testARegexFailureKeepsTheSourceText()
}//end class
