# Loyalty expiry forecast from the report engine

## Why
The expiry forecast of a loyalty programme (the points and accounts an inactivity policy is about to expire) was computed in `LoyaltyReportingService::getExpiryForecast`, which reads up to 10,000 accounts into PHP and sums them. The rest of the programme report already comes from the report engine (story ConductionNL/pipelinq#5660); this figure was split off as ConductionNL/pipelinq#6695.

## What changes
- The engine can already apply a date window per account through a filter with a date parameter (`lastActivityDate` `lt` `{"$param": "expiryCutoff"}`), so no engine change is needed.
- The template `loyalty` gains the date parameter `expiryCutoff` and two sections, `expiringAccounts` (a count) and `expiringPoints` (SUM of `currentBalance`), both over accounts last active before the cutoff that still hold points. The parameter defaults to 1970-01-01, so a render that does not name a cutoff counts nothing.
- `LoyaltyExpiryForecast` turns the programme's expiry policy and the window into the cutoff day and reads the two sections through `LoyaltyKpiReader::expiring()`. The expiry route answers from it.
- `getExpiryForecast` and its helpers are removed from `LoyaltyReportingService` and its interface, with their tests; `LoyaltyReportingService` no longer needs the account service.
- Register 1.27.0 to 1.28.0, no schema changed.

## Differences from the old forecast
- The cutoff is a whole day (the engine's date parameter is `Y-m-d`); the old code compared a timestamp. An account last active on the cutoff day itself is not counted.
- Reading the programme's policy (`inactivityMonths`, 12 when it names none) stays a few lines of PHP, because the engine cannot yet take a value from the programme object into a filter.

## Out of scope
The programme cost percentage (ConductionNL/pipelinq#7009).
