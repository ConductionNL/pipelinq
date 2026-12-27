# shared-labels Specification

## Purpose
One shared list of labels that articles, leads and clients pick from, managed by an administrator on Beheer, Marketing.

## Requirements

### Requirement: Labels are one shared list for articles, leads and customers

Pipelinq MUST keep its labels as `itemLabel` objects in its register, each with a unique `name` (case-insensitive). The lead and client forms MUST offer that list when a user labels an item, and MUST NOT accept a value that is not on it. An item MUST store the label's name. Articles live in portaliq (marketing-articles-move-to-portaliq) and keep the tags they carried; a rename in this list does not rewrite them.

#### Scenario: A colleague labels a lead
- **GIVEN** the labels afval, duurzaam, parkeren, ondernemers and evenementen
- **WHEN** Pieter labels a lead
- **THEN** he picks from those five, and cannot type "ondernemer"
@e2e exclude covered by tests/vitest/labelSelect.spec.js 'offers the shared list in alphabetical order and refuses a typed word' and 'the lead form' (vitest): the lead form's Labels select offers the shared itemLabel list and is not taggable, so a typed word is not accepted

### Requirement: An administrator manages the labels on Beheer, Marketing

The Labels card MUST list the labels, add one, rename one on double-click, and delete one. Only an administrator MUST be able to change the list; OpenRegister MUST refuse the write for anyone else.

#### Scenario: A deleted label stays on its items
@e2e exclude covered by SharedLabelsStoredByNameTest::testItemsStoreTheLabelNameNotAReference and testTheLabelObjectCascadesNowhere (phpunit): a lead and a client keep a label as its plain name and neither they nor the label object carry a reference or cascade, so deleting the label object cannot take the name off an item; adding an onDelete to the labels property fails it. Articles live in portaliq and are not covered here; the list no longer offering a deleted label is the Labels card's own read.
- **GIVEN** three articles labelled "parkeren"
- **WHEN** the administrator deletes "parkeren"
- **THEN** the list no longer offers it
- **AND** the three articles still show "parkeren"

#### Scenario: A renamed label follows its items
@e2e exclude covered by LabelRenameServiceTest::testARenamedLabelFollowsItsItems (phpunit): renaming the label rewrites it on the five leads (and the client carrying it) while an unrelated lead keeps its labels; skipping the rewrite fails it and four sibling tests.
- **GIVEN** five leads labelled "ondernemers"
- **WHEN** the administrator renames it to "ondernemers centrum"
- **THEN** the five leads carry "ondernemers centrum"
