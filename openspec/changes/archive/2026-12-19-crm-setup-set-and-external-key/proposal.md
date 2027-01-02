# Proposal: crm-setup-set-and-external-key

## Summary

An organisation that moves its CRM into Pipelinq from another tool needs two things that Pipelinq lacks. First, a lead and a ticket must be able to say which record they came from, so an import can be repeated without duplicates and a user can find a record by its old key. Second, a ready sales pipeline and a service pipeline with ticket categories should install as one configuration set, without demo data. Both are generic: no organisation, client or tool name is in the shipped configuration.

## Why

- A migration (here: an organisation leaving an issue tracker that held its sales pipeline and support desk) imports leads and tickets in batches. Without a stored source key, a second run creates duplicates. `ticket` can park a key in `channelMetadata`; `lead` has nowhere to put it.
- Example sets ship demo data. An organisation that brings its own data wants only the configuration: pipelines, stages and categories.

## What changes

- **External key**: `lead` and `ticket` gain `externalKey` (string, the record's key in the source tool) and `externalSystem` (string, the source tool's name). Together they identify the source record. Search finds a record by its external key. The properties come from a `register.d` fragment.
- **Configuration set `crm-sales-and-service`**: an example-set file with no demo records. It holds a "Sales" lead pipeline (Nieuw, Lead, Gekwalificeerd, Prospect, Offerte, then Gewonnen and Verloren as closed stages) and a "Service" ticket pipeline (Nieuw, In behandeling, Wacht op klant, Opgelost, Gesloten), with the ticket categories verstoring, klantvraag, implementatie, update, bug and wens. It installs through the wizard's example-data step and `occ openregister:example-set:install`, like every shipped set (change `example-set-wizard-step`).

## Impact

- Schema: two optional properties on two schemas. Existing objects are unaffected.
- No new PHP: the set uses the existing example-set installer.
- The importer that uses the external key lives outside this repository.

## Out of scope

- Hours (time entries).
- Any import code.
