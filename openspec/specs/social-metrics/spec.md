# social-metrics Specification

## Purpose
What a published post did. This capability owns the daily pull per publication, the normalisation to five numbers every network can answer, the follower count per account, and the page that ranks posts by engagement rate per network.

Meta and LinkedIn withdrew reach and impressions in June 2026. A report built on those numbers would simply have gone blank, so the stored shape is normalised and the provider's own payload is kept alongside it.

## Requirements

### Requirement: Every Publication's Numbers Are Pulled Daily and Normalised

A daily job SHALL read the numbers for every published publication and store them as views, likes, comments, shares and clicks, whatever the network called them. The provider's own payload SHALL be kept untouched alongside, so a later normalisation can be recomputed without a second pull. A number the network does not report SHALL stay zero rather than be guessed. The moment of the pull SHALL be recorded on the publication. A pull that fails for one publication SHALL NOT stop the rest.

#### Scenario: Five numbers are stored whatever the network reported
@e2e exclude covered by SocialMetricsServiceTest::testEachNetworkPayloadNormalisesToTheSameFiveNumbers (phpunit): a Mastodon and a LinkedIn publication each store views, likes, comments, shares and clicks after a pull, and a number the network does not report is 0; the X payload is normalised in BlueskyAndXAdapterTest::testXMetricsAndFollowers

- **GIVEN** publications on Mastodon, LinkedIn and X
- **WHEN** the daily metrics job runs
- **THEN** each SHALL carry views, likes, comments, shares and clicks
- **AND** a number its network does not report SHALL be zero
- **AND** each SHALL carry the moment it was read


#### Scenario: The provider's own payload is kept alongside
@e2e exclude covered by SocialMetricsServiceTest::testTheRawPayloadIsKeptBesideTheNormalisedNumbers (phpunit): a field the normalisation ignores stays in rawMetrics while the normalised likes are stored in metrics beside it

- **WHEN** a network's payload carries fields the normalisation does not use
- **THEN** the untouched payload SHALL be stored on the publication
- **AND** the normalised numbers SHALL be stored beside it, not instead of it


#### Scenario: One failing pull does not stop the rest
@e2e exclude covered by SocialMetricsServiceTest::testOneFailingPullDoesNotStopTheRest (phpunit): the good publication gets fresh likes, the failing one keeps its previous numbers and its account is marked as needing a relink

- **GIVEN** three published publications, one of whose accounts needs a reconnect
- **WHEN** the daily metrics job runs
- **THEN** the other two SHALL have fresh numbers
- **AND** the third SHALL keep its previous numbers and its account SHALL be marked as needing a reconnect


#### Scenario: Follower counts are refreshed per account
@e2e exclude covered by SocialMetricsServiceTest::testFollowerCountsAreRefreshedPerAccount (phpunit): the account carries its follower count and a non-empty followerCountAt after the refresh

- **WHEN** the daily metrics job runs
- **THEN** each connected account SHALL carry its follower count and the moment it was read


### Requirement: Posts Are Ranked by Engagement Rate Per Network

The social performance page SHALL rank publications by engagement rate within each network, where engagement is likes, comments and shares together and the rate is that total against the account's follower count at the time of the pull. Comparing a company page with 900 followers against a spokesperson with 4,000 on raw counts answers the wrong question. An account with no followers recorded SHALL show no rate rather than an error, and a publication with no numbers yet SHALL sort last rather than be dropped. The page SHALL render its rows before any per-publication lookup, never after one.

#### Scenario: The ranking divides engagement by followers
@e2e exclude covered by SocialMetricsServiceTest::testTheRankingUsesEngagementRateNotRawCounts (phpunit): 30 engagements on 1,000 followers get a higher engagementRate than 40 on 4,000; the ranking sorts on that rate, highest first (the order itself is asserted in testAPublicationWithNoNumbersSortsLastRatherThanVanishing)

- **GIVEN** two publications, one with 30 engagements on an account with 1,000 followers and one with 40 on an account with 4,000
- **WHEN** the ranking is computed
- **THEN** the first SHALL rank above the second


#### Scenario: An account with no followers is not divided by zero
@e2e exclude covered by SocialMetricsServiceTest::testAnAccountWithNoFollowersYieldsNoRate (phpunit): with no follower count the row's engagementRate is null and its engagement is still 5, without an error or infinity

- **GIVEN** a publication whose account has no follower count recorded
- **WHEN** the ranking is computed
- **THEN** it SHALL show no rate and SHALL NOT produce an error or an infinite value


#### Scenario: The performance page renders before its numbers

@e2e exclude covered by tests/vitest/socialPerformanceRanking.spec.js 'renders the heading and the table before the ranking arrives, with one request' (vitest): with the ranking request still pending the page shows its Social performance heading and the ranking table in its loading state, and the ranking is the only request made; hiding the heading while loading fails it.
- **WHEN** a marketer opens the Social performance page
- **THEN** the page SHALL render its heading and its ranking table without waiting on a per-publication lookup

### Requirement: Social performance is summed per network for a period

The app SHALL answer one row per network that published in the last N days (default 30): the number of publications, the summed views, likes, comments and shares, the follower count of that network's accounts, and the interaction rate as likes, comments and shares over views in percent, rounded to one decimal. A network with no views SHALL show no rate. The read SHALL refuse a user without marketing access, like the per-publication ranking.

#### Scenario: Two publications on one network add up
@e2e exclude covered by SocialMetricsServiceTest::testNetworkTotalsAddUpThePeriodPerNetwork (phpunit): two recent Mastodon publications are counted and summed, the 45-day-old one is left out, and the row carries the account's 2140 followers.

- **GIVEN** two Mastodon publications in the last 30 days, one older publication, and a Mastodon account with 2,140 followers
- **WHEN** the per-network totals are read
- **THEN** the Mastodon row SHALL count 2 publications, sum their numbers, carry 2,140 followers and leave the older publication out


#### Scenario: A user without marketing access is refused

- **WHEN** a user without marketing access asks for the per-network totals
- **THEN** the app SHALL answer 403 and SHALL NOT read any publication

@e2e exclude access check. Asserted by tests/Unit/Controller/SocialPostControllerTest.php (testNetworkPerformanceRefusesWithoutMarketingAccess).
