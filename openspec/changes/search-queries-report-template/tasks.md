# Tasks: search-queries-report-template

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [ ] Define the template `search-queries` in pipelinq's register configuration
- [ ] Parity test: old search query report code against the template on a fixture
  - [x] The fixture and the old code's figures for it, pinned by `SearchQueriesParityTest`
  - [ ] The engine half: the template rendered over the same fixture (needs openregister#17501)
- [ ] Point the screen, route, exports and schedules at the engine
- [ ] Remove the old classes, routes and tests
  - [ ] Move the raw read (`rows()`) to a reader class of its own for `KeywordProposals`
