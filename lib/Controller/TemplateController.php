<?php

/**
 * Pipelinq TemplateController.
 *
 * REST surface for CampaignTemplate entities. Endpoints delegate to
 * ComplianceService (member 03) which runs `validateTemplate()` before
 * any persist — so an email template missing the `{{unsubscribe_link}}`
 * token or a physical-address footer is rejected at the controller
 * boundary. `createdBy` is sourced from IUserSession (ADR-005).
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ArticleServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ComplianceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PhysicalAddressRendererInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Marketing\MailBlockRenderer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Defaults;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST controller for CampaignTemplate entities.
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#templatecontroller-task-2.8-of-giant
 */
class TemplateController extends Controller {
	/**
	 * The template fields a create or update takes from the request, as strings.
	 */
	private const TEMPLATE_FIELDS = [
		'name',
		'channel',
		'subject',
		'bodyHtml',
		'bodyText',
		'senderName',
		'senderEmail',
		'replyTo',
		'footerOverride',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ComplianceServiceInterface $complianceService Compliance + template repo.
	 * @param ArticleServiceInterface $articleService Article reader and `{{articles}}` renderer.
	 * @param IUserSession $userSession Current user session.
	 * @param ObjectOwnerAccessPolicy $policy Per-object owner access policy.
	 * @param PhysicalAddressRendererInterface $addressRenderer Puts the template's physical address into the preview.
	 * @param MailBlockRenderer $blockRenderer Renders Blocks-mode templates to the bodies that are sent.
	 * @param Defaults|null $defaults The theming colour for buttons.
	 */
	public function __construct(
		IRequest $request,
		private readonly ComplianceServiceInterface $complianceService,
		private readonly ArticleServiceInterface $articleService,
		private readonly IUserSession $userSession,
		private readonly ObjectOwnerAccessPolicy $policy,
		private readonly PhysicalAddressRendererInterface $addressRenderer,
		private readonly MailBlockRenderer $blockRenderer = new MailBlockRenderer(),
		private readonly ?Defaults $defaults = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/templates — paginated list.
	 *
	 * @param int $page 1-based page number.
	 * @param int $limit Page size.
	 *
	 * @return JSONResponse `{data[], pagination}`.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function index(int $page = 1, int $limit = 20): JSONResponse {
		// Message templates carry customer-facing copy and compliance state —
		// a CRM capability. Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$envelope = $this->complianceService->listTemplates(page: $page, limit: $limit);
		return new JSONResponse($envelope);
	}//end index()

	/**
	 * GET /api/templates/articles — the published portaliq articles a template may embed.
	 *
	 * Marketing articles live in portaliq; without portaliq the answer is
	 * `available: false` and an empty list, so the picker can say why.
	 *
	 * @return JSONResponse `{available, data[]}`.
	 *
	 * @spec openspec/changes/archive/2026-12-07-marketing-articles-move-to-portaliq/specs/marketing-ui/spec.md#requirement-the-templates-form-lets-a-marketer-pick-articles
	 */
	#[NoAdminRequired]
	public function articles(): JSONResponse {
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		return new JSONResponse($this->articleService->publishedArticles());
	}//end articles()

	/**
	 * POST /api/templates — create after compliance validation.
	 *
	 * @return JSONResponse 201 with the template or 400 generic error.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$user = $this->crmGate()->requirePrivilegedUserId();
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$payload = $this->collectTemplateBody();
		$result = $this->complianceService->createTemplate(payload: $payload, createdByUid: $user);
		return $this->renderResult(result: $result, successStatus: Http::STATUS_CREATED);
	}//end create()

	/**
	 * GET /api/templates/:id — fetch one CampaignTemplate.
	 *
	 * @param string $id Template UUID or slug.
	 *
	 * @return JSONResponse 200 with the template or 404 generic.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $id): JSONResponse {
		// Message templates carry customer-facing copy and compliance state —
		// a CRM capability. Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$template = $this->templateOrNotFound(id: $id);
		if ($template instanceof JSONResponse) {
			return $template;
		}

		return new JSONResponse($template);
	}//end show()

	/**
	 * PATCH /api/templates/:id — patch a template after re-validation.
	 *
	 * @param string $id Template UUID or slug.
	 *
	 * @return JSONResponse 200 with the patched template or 400 / 404.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		// Message templates carry customer-facing copy and compliance state —
		// a CRM capability. Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$patch = $this->collectTemplateBody();
		$result = $this->complianceService->patchTemplate(templateId: $id, patch: $patch);
		return $this->renderResult(result: $result, successStatus: Http::STATUS_OK);
	}//end update()

	/**
	 * GET /api/templates/:id/preview — the bodies as they will be sent.
	 *
	 * The preview runs the same `{{articles}}` expansion and physical-address
	 * placement the send path runs, so what a marketer reads before sending
	 * is produced by the code that will do the sending. Per-recipient tokens are deliberately left in
	 * place: a preview showing one recipient's address would say nothing
	 * about whether the token is there at all.
	 *
	 * @param string $id Template UUID or slug.
	 *
	 * @return JSONResponse The expanded bodies and the embedded articles, or 404.
	 *
	 * @spec openspec/specs/marketing-ui/spec.md#requirement-the-templates-form-lets-a-marketer-pick-articles
	 */
	#[NoAdminRequired]
	public function preview(string $id): JSONResponse {
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$template = $this->templateOrNotFound(id: $id);
		if ($template instanceof JSONResponse) {
			return $template;
		}

		return new JSONResponse($this->templatePreview(template: $template));
	}//end preview()

	/**
	 * POST /api/templates/render: what unsaved blocks will send.
	 *
	 * The Blocks editor's preview. It renders with the same renderer the save
	 * uses, then runs the articles expansion and the physical-address
	 * placement the send path runs, so the marketer sees what will be sent.
	 *
	 * @return JSONResponse `{renderedHtml, renderedText, bodyHtml, bodyText}`, or 401 / 403.
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-the-preview-shows-what-will-be-sent-req-mbe-002
	 *
	 * @no-admin-idor-exempt guarded in the body by crmGate()->requirePrivilegedUserId(), which answers 401/403 to
	 *   a caller without the CRM privilege.
	 */
	#[NoAdminRequired]
	public function render(): JSONResponse {
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$rendered = $this->blockRenderer->render(blocks: $this->arrayParam(name: 'blocks'), options: $this->renderOptions());
		$articles = $this->articleService->loadArticlesByIds(articleIds: $this->arrayParam(name: 'articleIds'));

		return new JSONResponse($this->renderedPreview(rendered: $rendered, articles: $articles));
	}//end render()

	/**
	 * The preview of a stored template: subject, sendable bodies and the embedded articles.
	 *
	 * @param array<string, mixed> $template The stored template.
	 *
	 * @return array<string, mixed>
	 */
	private function templatePreview(array $template): array {
		$articles = $this->templateArticles(template: $template);

		return [
			'subject' => (string)($template['subject'] ?? ''),
			...$this->sendableBodies(
				bodies: $this->templateBodies(template: $template),
				articles: $articles,
				footer: (string)($template['footerOverride'] ?? '')
			),
			'articles' => $this->articleSummaries(articles: $articles),
		];
	}//end templatePreview()

	/**
	 * The articles a stored template embeds.
	 *
	 * @param array<string, mixed> $template The stored template.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function templateArticles(array $template): array {
		$ids = ($template['articleIds'] ?? []);
		if (is_array($ids) === false) {
			$ids = [];
		}

		return $this->articleService->loadArticlesByIds(articleIds: $ids);
	}//end templateArticles()

	/**
	 * The stored HTML and text bodies of a template, keyed by article format.
	 *
	 * @param array<string, mixed> $template The stored template.
	 *
	 * @return array<string, string>
	 */
	private function templateBodies(array $template): array {
		return [
			ArticleServiceInterface::FORMAT_HTML => (string)($template['bodyHtml'] ?? ''),
			ArticleServiceInterface::FORMAT_TEXT => (string)($template['bodyText'] ?? ''),
		];
	}//end templateBodies()

	/**
	 * Title and summary of each embedded article.
	 *
	 * @param array<int, array<string, mixed>> $articles The embedded articles.
	 *
	 * @return array<int, array{title: string, summary: string}>
	 */
	private function articleSummaries(array $articles): array {
		return array_map(
			static fn (array $article): array => [
				'title' => (string)($article['title'] ?? ''),
				'summary' => (string)($article['summary'] ?? ''),
			],
			$articles,
		);
	}//end articleSummaries()

	/**
	 * A request parameter that must be a list; anything else reads as empty.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed>
	 */
	private function arrayParam(string $name): array {
		$value = $this->request->getParam($name);
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayParam()

	/**
	 * What the Blocks preview answers: the rendered bodies a save stores, and the bodies as they will be sent.
	 *
	 * @param array{html: string, text: string} $rendered The rendered blocks.
	 * @param array<int, array<string, mixed>>  $articles The embedded articles.
	 *
	 * @return array<string, string>
	 */
	private function renderedPreview(array $rendered, array $articles): array {
		return [
			// What a save stores: kept as the HTML body when the marketer
			// switches from Blocks to HTML.
			'renderedHtml' => $rendered['html'],
			'renderedText' => $rendered['text'],
			...$this->sendableBodies(
				bodies: [
					ArticleServiceInterface::FORMAT_HTML => $rendered['html'],
					ArticleServiceInterface::FORMAT_TEXT => $rendered['text'],
				],
				articles: $articles,
				footer: (string)$this->request->getParam('footerOverride', '')
			),
		];
	}//end renderedPreview()

	/**
	 * The HTML and text bodies as they will be sent: articles expanded, then
	 * the physical address placed.
	 *
	 * @param array<string, string>            $bodies   The bodies keyed by article format.
	 * @param array<int, array<string, mixed>> $articles The embedded articles.
	 * @param string                           $footer   The footer override.
	 *
	 * @return array{bodyHtml: string, bodyText: string}
	 */
	private function sendableBodies(array $bodies, array $articles, string $footer): array {
		$out = [];
		foreach (['bodyHtml' => ArticleServiceInterface::FORMAT_HTML, 'bodyText' => ArticleServiceInterface::FORMAT_TEXT] as $key => $format) {
			$out[$key] = $this->addressRenderer->render(
				body: $this->articleService->expandArticlesMarker(
					body: $bodies[$format],
					articles: $articles,
					format: $format,
				),
				footerOverride: $footer,
				format: $format,
			);
		}

		return $out;
	}//end sendableBodies()

	/**
	 * POST /api/templates/:id/validate — run the compliance check on a stored
	 * template without saving anything, so the blast wizard can refuse a
	 * non-compliant template before a blast is created from it.
	 *
	 * The channel comes from the request, falling back to the template's own.
	 * SMS templates always pass: the footer rule is email-specific.
	 *
	 * @param string $id Template UUID or slug.
	 *
	 * @return JSONResponse `{valid, error}`, or 404.
	 *
	 * @spec openspec/specs/marketing-ui/spec.md#scenario-email-template-validated-before-save
	 */
	#[NoAdminRequired]
	public function validate(string $id): JSONResponse {
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$template = $this->templateOrNotFound(id: $id);
		if ($template instanceof JSONResponse) {
			return $template;
		}

		$channel = (string)$this->request->getParam('channel', (string)($template['channel'] ?? 'email'));
		$error = $this->complianceService->validateTemplate(templateData: $template, channel: $channel);

		return new JSONResponse(['valid' => ($error === null), 'error' => $error]);
	}//end validate()

	/**
	 * Collect a sanitised template body from the fields the request carries.
	 * A field it leaves out is left out here too, so a partial PATCH keeps
	 * the template's value instead of blanking it; create fills the gaps with
	 * its own defaults. Any client-supplied `createdBy` / `createdAt` is
	 * dropped so the server stamp wins.
	 *
	 * @return array<string, mixed> Sanitised payload.
	 */
	private function collectTemplateBody(): array {
		$body = [];
		foreach (self::TEMPLATE_FIELDS as $field) {
			$value = $this->request->getParam($field);
			if ($value !== null) {
				$body[$field] = (string)$value;
			}
		}

		$articleIds = $this->request->getParam('articleIds');
		if ($articleIds !== null) {
			$body['articleIds'] = $articleIds;
		}

		return $this->withRenderedBlocks(body: $body);
	}//end collectTemplateBody()

	/**
	 * In Blocks mode, render the blocks into the bodies that are stored and sent.
	 *
	 * The server renders on every save, so the HTML that is sent is always
	 * the HTML the blocks make; a body the browser sent alongside is ignored.
	 *
	 * @param array<string, mixed> $body The collected body.
	 *
	 * @return array<string, mixed> The body, with bodyHtml and bodyText rendered in Blocks mode.
	 *
	 * @spec openspec/changes/marketing-block-editor/specs/mail-block-editor/spec.md#requirement-saved-blocks-become-mail-safe-html-req-mbe-003
	 */
	private function withRenderedBlocks(array $body): array {
		$mode = $this->requestedEditorMode();
		if ($mode !== null) {
			$body['editorMode'] = $mode;
		}

		if (($body['editorMode'] ?? null) !== 'blocks') {
			return $body;
		}

		$body['blocks'] = $this->blockRenderer->normalise(blocks: $this->arrayParam(name: 'blocks'));
		$rendered       = $this->blockRenderer->render(blocks: $body['blocks'], options: $this->renderOptions());
		$body['bodyHtml'] = $rendered['html'];
		$body['bodyText'] = $rendered['text'];

		return $body;
	}//end withRenderedBlocks()

	/**
	 * The editor mode the request asks to store: `blocks` when asked for, `html` for any other value, null when absent.
	 *
	 * @return string|null
	 */
	private function requestedEditorMode(): ?string {
		$mode = $this->request->getParam('editorMode');
		if ($mode === null) {
			return null;
		}

		if ($mode === 'blocks') {
			return 'blocks';
		}

		return 'html';
	}//end requestedEditorMode()

	/**
	 * The renderer options: the theming colour for buttons.
	 *
	 * @return array<string, string> The options.
	 */
	private function renderOptions(): array {
		if ($this->defaults === null) {
			return [];
		}

		return ['primaryColor' => $this->defaults->getColorPrimary()];
	}//end renderOptions()

	/**
	 * Map a service result to a JSONResponse with the right status.
	 *
	 * @param array{template?: array<string, mixed>, error?: string} $result Service result.
	 * @param int $successStatus HTTP status on success.
	 *
	 * @return JSONResponse
	 */
	private function renderResult(array $result, int $successStatus): JSONResponse {
		if (isset($result['error']) === true) {
			$status = Http::STATUS_BAD_REQUEST;
			if ($result['error'] === 'Template not found') {
				$status = Http::STATUS_NOT_FOUND;
			}

			return new JSONResponse(['error' => $result['error']], $status);
		}

		return new JSONResponse($result['template'] ?? null, $successStatus);
	}//end renderResult()

	/**
	 * The template with that id or slug, or the 404 response when there is none.
	 *
	 * @param string $id Template UUID or slug.
	 *
	 * @return array<string, mixed>|JSONResponse The template, or the 404 response.
	 */
	private function templateOrNotFound(string $id): array|JSONResponse {
		$template = $this->complianceService->getTemplateById(templateId: $id);
		if ($template === null) {
			return $this->notFound();
		}

		return $template;
	}//end templateOrNotFound()

	/**
	 * Generic 404 response.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * The caller check shared by the marketing controllers.
	 *
	 * @return CrmCallerGate The gate.
	 */
	private function crmGate(): CrmCallerGate {
		return new CrmCallerGate(userSession: $this->userSession, policy: $this->policy);
	}//end crmGate()
}//end class
