# A client opens the papers of its contract on the portal

## Why
Board conduction/PtDocuments draws the folders Contracten, SLA, Privacy and Rapportages on a client's Documenten page. portaliq's change `client-documents-overview` decided (Q1, 16 Dec 2026) that the SLA and the processing agreement are attachments of the pipelinq contract, exposed to the portal scoped on the client. Until now `clientContracts` listed the contracts but none of their papers.

## What changes
- `clientContracts` declares a `documents` provider, `contractDocuments`: the files on the contract that Conduction released (published in OpenRegister, which is a share). Portaliq calls it only after it proved the contract is the organisation's, through its per-object route, and never sends the file reference to the browser.
- Each entry carries a `group`, the folder it belongs in, from the words of its file name: SLA (sla, service level, dienstverleningsovereenkomst), Privacy (verwerkersovereenkomst, processing agreement, DPA, privacy), Rapportages (rapport, report, runbook, overzicht), otherwise Contracten.
- The organisation's Contracten page gets one Documenten card under the contracts with the papers of every contract, headed by folder (portaliq `eachRecord`, `together`, `groupBy`).

## Out of scope
- portaliq's Documenten page table using the folders as sources (client-documents-overview task 4), a portaliq PR.
- Reports from stackiq.
