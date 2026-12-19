# Tasks: crm-setup-set-and-external-key

- [x] 1.1 `register.d` fragment adding `externalKey` and `externalSystem` (string, optional, searchable) to `lead` and `ticket`. Verify: `npm run check:specs` and a PHPUnit that reads the merged register.
- [ ] 1.2 Configuration set `lib/Settings/example-sets/crm-sales-and-service.json`: the Sales lead pipeline, the Service ticket pipeline and the ticket categories, no demo records, no organisation names. Verify: the example-set PHPUnit (the set lists in the wizard) and an install on a local stack that reads back two pipelines.
- [ ] 1.3 Search finds a lead and a ticket by `externalKey`. Verify: Playwright on the lead and ticket lists.
- [ ] 1.4 Archive the change.
