<?php
/**
 * Tests for MailBlockRenderer (marketing-block-editor).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\MailBlockRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Blocks become one mail-safe HTML body and a plain-text twin.
 */
class MailBlockRendererTest extends TestCase {

	/**
	 * Render blocks with the default options.
	 *
	 * @param array<int, array<string, mixed>> $blocks The blocks.
	 *
	 * @return array{html: string, text: string} The output.
	 */
	private function render(array $blocks): array {
		return (new MailBlockRenderer())->render(blocks: $blocks, options: ['primaryColor' => '#123456']);
	}//end render()

	/**
	 * A script in a heading is sent as text, never as an element.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-saved-blocks-become-mail-safe-html-req-mbe-003
	 */
	public function testAScriptInAHeadingIsText(): void {
		$out = $this->render([['id' => 'h', 'type' => 'heading', 'props' => ['text' => '<script>alert(1)</script>', 'level' => 1]]]);

		$this->assertStringNotContainsString('<script', $out['html']);
		$this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $out['html']);
		$this->assertStringContainsString('<h1', $out['html']);
	}//end testAScriptInAHeadingIsText()

	/**
	 * The footer is always there, last, with both compliance tokens.
	 *
	 * A marketer who typed the tokens away still sends them, and a block list
	 * without a footer gets one: that is what makes Blocks mode pass the
	 * compliance check by construction.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-saved-blocks-become-mail-safe-html-req-mbe-003
	 */
	public function testTheFooterAlwaysCarriesBothTokens(): void {
		$out = $this->render(
			[
				['id' => 'f', 'type' => 'footer', 'props' => ['text' => 'Sent by us']],
				['id' => 'h', 'type' => 'heading', 'props' => ['text' => 'Autumn news']],
			]
		);

		$this->assertStringContainsString('{{unsubscribe_link}}', $out['html']);
		$this->assertStringContainsString('{{physical_address}}', $out['html']);
		$this->assertGreaterThan(strpos($out['html'], 'Autumn news'), strpos($out['html'], 'Sent by us'));
		$this->assertStringContainsString('{{unsubscribe_link}}', $out['text']);

		$bare = $this->render([['id' => 'h', 'type' => 'heading', 'props' => ['text' => 'Only a heading']]]);
		$this->assertStringContainsString('{{unsubscribe_link}}', $bare['html']);
		$this->assertStringContainsString('{{physical_address}}', $bare['html']);
	}//end testTheFooterAlwaysCarriesBothTokens()

	/**
	 * Markdown keeps its allow-list and nothing else; links keep three schemes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-saved-blocks-become-mail-safe-html-req-mbe-003
	 */
	public function testMarkdownKeepsItsAllowList(): void {
		$out = $this->render(
			[
				[
					'id' => 't',
					'type' => 'text',
					'props' => ['markdown' => "Hello **bold** and *it*.\n\n- one\n- two\n\n[site](https://example.nl) [bad](javascript:alert(1)) [mail](mailto:a@b.nl) <b>raw</b>"],
				],
			]
		);

		$this->assertStringContainsString('<strong>bold</strong>', $out['html']);
		$this->assertStringContainsString('<em>it</em>', $out['html']);
		$this->assertStringContainsString('<li', $out['html']);
		$this->assertStringContainsString('href="https://example.nl"', $out['html']);
		$this->assertStringContainsString('href="mailto:a@b.nl"', $out['html']);
		$this->assertStringNotContainsString('javascript:', $out['html']);
		$this->assertStringNotContainsString('<b>', $out['html']);
		$this->assertStringContainsString('&lt;b&gt;raw&lt;/b&gt;', $out['html']);
		$this->assertStringContainsString('bold', $out['text']);
		$this->assertStringNotContainsString('**', $out['text']);
	}//end testMarkdownKeepsItsAllowList()

	/**
	 * An image needs an http(s) address; a button keeps its colour and link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-saved-blocks-become-mail-safe-html-req-mbe-003
	 */
	public function testImagesAndButtonsKeepTheirRules(): void {
		$out = $this->render(
			[
				['id' => 'i1', 'type' => 'image', 'props' => ['src' => 'https://cdn.example.nl/a.png', 'alt' => 'A tree', 'href' => 'https://example.nl']],
				['id' => 'i2', 'type' => 'image', 'props' => ['src' => 'data:image/png;base64,AAAA', 'alt' => 'Hidden']],
				['id' => 'b1', 'type' => 'button', 'props' => ['label' => 'Read more', 'href' => 'https://www.example.nl']],
				['id' => 'b2', 'type' => 'button', 'props' => ['label' => 'Bad', 'href' => 'javascript:alert(1)', 'color' => 'red;x:y']],
				['id' => 'a', 'type' => 'articles', 'props' => []],
				['id' => 'd', 'type' => 'divider', 'props' => []],
				['id' => 's', 'type' => 'spacer', 'props' => ['height' => 24]],
			]
		);

		$this->assertStringContainsString('src="https://cdn.example.nl/a.png"', $out['html']);
		$this->assertStringContainsString('alt="A tree"', $out['html']);
		$this->assertStringNotContainsString('data:image', $out['html']);
		$this->assertStringContainsString('href="https://www.example.nl"', $out['html']);
		$this->assertStringContainsString('#123456', $out['html']);
		$this->assertStringNotContainsString('javascript:', $out['html']);
		$this->assertStringNotContainsString('red;x:y', $out['html']);
		$this->assertStringContainsString('{{articles}}', $out['html']);
		$this->assertStringContainsString('<hr', $out['html']);
		$this->assertStringContainsString('Read more: https://www.example.nl', $out['text']);
		$this->assertStringContainsString('width="600"', $out['html']);
	}//end testImagesAndButtonsKeepTheirRules()

	/**
	 * Unknown block types and malformed entries are dropped, not sent.
	 *
	 * @return void
	 */
	public function testUnknownBlocksAreDropped(): void {
		$out = $this->render([['type' => 'iframe', 'props' => ['src' => 'https://x']], 'junk', ['type' => 'heading', 'props' => 'x']]);

		$this->assertStringNotContainsString('iframe', $out['html']);
		$this->assertStringContainsString('{{unsubscribe_link}}', $out['html']);
	}//end testUnknownBlocksAreDropped()

	/**
	 * Block lists are normalised: known types, a footer last, ids kept.
	 *
	 * @return void
	 */
	public function testNormaliseKeepsKnownBlocksAndOneFooterLast(): void {
		$blocks = (new MailBlockRenderer())->normalise(
			blocks: [
				['id' => 'f', 'type' => 'footer', 'props' => ['text' => 'x']],
				['id' => 'h', 'type' => 'heading', 'props' => ['text' => 'y']],
				['id' => 'z', 'type' => 'iframe', 'props' => []],
			]
		);

		$this->assertSame(['heading', 'footer'], array_column($blocks, 'type'));
		$this->assertSame('h', $blocks[0]['id']);
	}//end testNormaliseKeepsKnownBlocksAndOneFooterLast()
	/**
	 * Every text block shape, exactly: paragraphs and line breaks, a bulleted
	 * and a numbered list (each item its own plain paragraph), Windows line
	 * ends, and an empty block that renders nothing. Every normalise rule
	 * too: non-list and unknown blocks are dropped, missing ids take the
	 * type and position, non-list props become none, the first footer wins
	 * and goes last, a missing footer is added.
	 *
	 * @return void
	 */
	public function testEveryTextAndNormaliseShape(): void {
		$renderer = new MailBlockRenderer();
		$rendered = $renderer->render(blocks: [
			['type' => 'text', 'props' => ['markdown' => "Hallo\r\nwereld\r\n\r\n- een\n* twee\n\n1. drie\n2. vier"]],
			['type' => 'text', 'props' => ['markdown' => '  ']],
		]);
		$this->assertStringContainsString('<p style="margin:0 0 12px;">Hallo<br>wereld</p><ul style="margin:0 0 12px;padding-left:24px;"><li style="margin:0 0 4px;">een</li><li style="margin:0 0 4px;">twee</li></ul><ol style="margin:0 0 12px;padding-left:24px;"><li style="margin:0 0 4px;">drie</li><li style="margin:0 0 4px;">vier</li></ol>', $rendered['html']);
		$this->assertStringStartsWith("Hallo\nwereld\n\n- een\n\n- twee\n\n- drie\n\n- vier\n\n", $rendered['text']);

		$this->assertSame(
			[
				['id' => 'heading-1', 'type' => 'heading', 'props' => []],
				['id' => 'b-3', 'type' => 'text', 'props' => ['markdown' => 'x']],
				['id' => 'f-1', 'type' => 'footer', 'props' => ['a' => 1]],
			],
			$renderer->normalise(blocks: ['junk', ['type' => 'heading', 'props' => 'bad'], ['type' => 'mystery'], ['id' => 'b-3', 'type' => 'text', 'props' => ['markdown' => 'x']], ['id' => 'f-1', 'type' => 'footer', 'props' => ['a' => 1]], ['id' => 'f-2', 'type' => 'footer']])
		);
		$this->assertSame([['id' => 'footer', 'type' => 'footer', 'props' => []]], $renderer->normalise(blocks: []));
	}//end testEveryTextAndNormaliseShape()

	/**
	 * The stored editor fields: only the keys the input carries, an unknown
	 * mode is `html`, blocks become a list and a non-list is no blocks.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-html-templates-keep-working-req-mbe-004
	 */
	public function testStoredFieldsKeepOnlyTheKeysTheInputCarries(): void {
		$renderer = new MailBlockRenderer();

		$this->assertSame([], $renderer->storedFields(input: ['subject' => 'x']));
		$this->assertSame(['editorMode' => 'blocks'], $renderer->storedFields(input: ['editorMode' => 'blocks']));
		$this->assertSame(['editorMode' => 'html'], $renderer->storedFields(input: ['editorMode' => 'wysiwyg']));
		$this->assertSame(['editorMode' => 'html'], $renderer->storedFields(input: ['editorMode' => null]));
		$this->assertSame(
			['editorMode' => 'blocks', 'blocks' => [['type' => 'text'], ['type' => 'footer']]],
			$renderer->storedFields(input: ['editorMode' => 'blocks', 'blocks' => ['a' => ['type' => 'text'], 'b' => ['type' => 'footer']]])
		);
		$this->assertSame(['blocks' => []], $renderer->storedFields(input: ['blocks' => 'not a list']));
	}//end testStoredFieldsKeepOnlyTheKeysTheInputCarries()

	/**
	 * A block without properties is stored with `props` as an object, which
	 * OpenRegister's `props: object` accepts; an empty array it refuses.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-a-marketer-builds-an-email-template-from-blocks-req-mbe-001
	 */
	public function testABlockWithoutPropertiesIsStoredWithAnObject(): void {
		$stored = (new MailBlockRenderer())->storedFields(
			input: ['blocks' => [['id' => 'd', 'type' => 'divider', 'props' => []], ['id' => 'h', 'type' => 'heading', 'props' => ['text' => 'Hi']]]]
		);

		$this->assertInstanceOf(expected: \stdClass::class, actual: $stored['blocks'][0]['props']);
		$this->assertSame(expected: '{}', actual: json_encode(value: $stored['blocks'][0]['props']));
		$this->assertSame(expected: ['text' => 'Hi'], actual: $stored['blocks'][1]['props']);
	}//end testABlockWithoutPropertiesIsStoredWithAnObject()
}//end class
