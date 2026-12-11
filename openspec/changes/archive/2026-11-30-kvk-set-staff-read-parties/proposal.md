---
kind: code
---

# Proposal: kvk-set-staff-read-parties

## Summary

The kvk example set sets `crm_read_group` to the cast's staff group, as the Zuiddrecht set does for its case
handlers. Every KvK colleague then reads the clients, contacts, contact moments and indicators that Dossiq's
party panel shows, and writes none of them. The KCC group keeps its full CRM rights through `crm_group`.

## Motivation

A local build of the KvK demo stack showed no Pipelinq data to the KvK staff: the register access names `sales`
and the configured CRM groups, and the kvk set named only the KCC group. A registration employee who opens a case
in Dossiq saw no contact moments of the entrepreneur. The generic mechanism exists (register-access, the read
group); the set did not use it.

## Scope

- `lib/Settings/example-sets/kvk.json`: `appConfig` gains `crm_read_group` = `{{cast:medewerkers.gid}}`.
- A unit test that the kvk set names the cast's staff group as the read group.
- No code change: RegisterAccessSync already applies a read group written by an example set (background job,
  settings save or next import).
