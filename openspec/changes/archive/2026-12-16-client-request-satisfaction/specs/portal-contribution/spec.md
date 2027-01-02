## ADDED Requirements

### Requirement: A ticket keeps the customer's rating of it

A ticket SHALL keep `satisfaction`, the `averageRating` (1 to 5) of the latest
survey response whose `linkedEntityId` is the ticket. It SHALL copy no answers,
NPS score, verbatim or contact. The `clientRequests` collection SHALL project it.

#### Scenario: The customer rates a resolved ticket

- **GIVEN** resolved ticket `t-1` without `satisfaction`
- **WHEN** a survey response with `linkedEntityId` `t-1` and `averageRating` 4.8 is created
- **THEN** `t-1`'s `satisfaction` is 4.8

#### Scenario: A response without a rating changes nothing

- **GIVEN** ticket `t-1` with `satisfaction` 4
- **WHEN** a survey response about `t-1` with only a verbatim answer is created
- **THEN** `t-1`'s `satisfaction` stays 4
