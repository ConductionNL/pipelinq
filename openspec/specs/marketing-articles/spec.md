# marketing-articles Specification

## Purpose
The content hub. An article is a piece of writing the tenant owns: a markdown body, a hero image, a summary, links and tags, written once and reused by a mailing, a social post and a public page. It carries a lifecycle from draft to published, a mark when an agent drafted it, and an answer to the question a marketer actually asks before rewriting anything: where has this already been used?

## Requirements

### Requirement: pipelinq reads marketing articles from portaliq

pipelinq SHALL NOT store marketing articles. Where pipelinq needs an article (an `{{articles}}` block in a campaign template, a social post, a campaign page) it SHALL hold the id of an article in portaliq's `article` schema and read it from the `portaliq` register through OpenRegister. It SHALL check that the app `portaliq` is installed before reading. When portaliq is absent, the block SHALL render nothing and the send SHALL go ahead.

#### Scenario: A template renders a portaliq article
@e2e exclude covered by tests/Unit/Service/ArticleServiceTest.php::testArticlesAreReadFromPortaliqInTheNamedOrder and ::testHtmlBlockRendersTitleSummaryAndHero and tests/Unit/Controller/TemplateControllerPreviewTest.php::testPreviewExpandsBothBodies (phpunit): the template's articles are read from portaliq's article schema in the order named, the `{{articles}}` marker is replaced by each article's title and summary in the HTML and text bodies, and the preview answer carries both expanded bodies with the articles' titles and summaries. The preview screen itself is not driven.
@e2e exclude covered by ArticleServiceTest::testHtmlBlockRendersTitleSummaryAndHero and ::testTextBlockRendersTitleAndSummary (phpunit): the article block of a template shows the title and summary in both bodies where the `{{articles}}` marker stood; and by TemplateControllerPreviewTest::testPreviewExpandsBothBodies (phpunit): the preview of a template loads the template's `articleIds`, expands both bodies with them and returns each article's title and summary. The preview test replaces the marker expansion with a stub, so only the two tests together prove the scenario end to end; no test previews a real article through the blast wizard

- **GIVEN** a published article in portaliq, and a campaign template whose `articleIds` names it and whose body carries `{{articles}}`
- **WHEN** a marketer previews a blast built on that template
- **THEN** the preview SHALL show the article's title and summary where the marker stood

#### Scenario: Without portaliq the block renders empty and nothing fails
@e2e exclude covered by ArticleServiceTest::testWithoutPortaliqTheBlockRendersEmptyAndTheReasonIsLogged and MailTransportServiceEdgesTest::testAnArticleListThatIsNotAListEmbedsNoArticles (phpunit): without portaliq loadArticlesByIds answers no articles and {{articles}} expands to nothing ('<p>Hallo</p><p>Groet</p>'), and a delivery with no articles is still sent


- **GIVEN** portaliq is not installed
- **WHEN** a blast built on a template with `{{articles}}` is sent
- **THEN** the marker SHALL be replaced by nothing and the blast SHALL be sent

### Requirement: pipelinq tells portaliq where an article is used

pipelinq SHALL answer portaliq's request for the usages of an article with every campaign template, blast and social post that names it, each with its id, display name, kind and a link into pipelinq. The answer SHALL be derived at read time and SHALL NOT be written to the article.

#### Scenario: A template and a blast show up as usages in portaliq
@e2e exclude covered by ArticleUsageListenerTest::testATemplateAndItsBlastAreReported (phpunit): for an article's usage request the listener reports the template naming it and the blast built on that template, each with a link into pipelinq, and nothing unrelated

- **GIVEN** a portaliq article named by one pipelinq campaign template and a blast built on that template
- **WHEN** a marketer opens the article in portaliq
- **THEN** its usage list SHALL name the template and the blast, each linking into pipelinq

### Requirement: Existing pipelinq articles move to portaliq once

A repair step SHALL copy every pipelinq `article` object into portaliq's `article` schema with every property intact and `legacyRef` set to `pipelinq:<uuid>`, SHALL rewrite `campaignTemplate.articleIds` and `socialPost.articleId` to the new ids, and SHALL be idempotent. It SHALL report how many articles moved, were already moved and failed. It SHALL do nothing, and say so, when portaliq or its `article` schema is absent.

#### Scenario: Running the move twice moves nothing the second time

@e2e exclude a repair step has no browser surface; covered by MoveMarketingArticlesToPortaliqTest.

- **GIVEN** three pipelinq articles, one named by a campaign template
- **WHEN** the repair step runs twice
- **THEN** portaliq SHALL hold exactly three articles with a `legacyRef`
- **AND** the template SHALL name the portaliq id
- **AND** the second run SHALL report three already moved and none moved
