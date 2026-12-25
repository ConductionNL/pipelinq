# Tasks: crm-setup-set-and-external-key

- [x] 1.1 `register.d` fragment adding `externalKey` and `externalSystem` (string, optional, searchable) to `lead` and `ticket`. Verify: `npm run check:specs` and a PHPUnit that reads the merged register.
- [x] 1.2 Configuration set `lib/Settings/example-sets/crm-sales-and-service.json`: the Sales lead pipeline, the Service ticket pipeline and the ticket categories, no demo records, no organisation names. Verify: the example-set PHPUnit (the set lists in the wizard) and an install on a local stack that reads back two pipelines. Done: PHPUnit CrmSalesAndServiceSetTest; local install read back 2 pipelines and 6 categories. Needs the cast file openregister#16470 to install.
- [x] 1.3 Search finds a lead and a ticket by `externalKey`. Verify: Playwright on the lead and ticket lists. Done: `tests/e2e/external-key-search.spec.ts`, 2 passed on a local stack; red when the lead carries another key.
- [x] 1.4 Archive the change. Done: requirements in `openspec/specs/crm-setup-set/spec.md`.
