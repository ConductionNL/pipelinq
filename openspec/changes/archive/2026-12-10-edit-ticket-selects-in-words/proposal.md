---
kind: code
depends_on: []
---

# Proposal: edit-ticket-selects-in-words

Board PqEditTicket draws Categorie ("Vergunningen"), Benodigde vaardigheid ("Evenementen en vergunningen") and Fase as selects that name their values. The live-pipelinq-5 pixel pass (7 Dec) lists under Open: "PqEditTicket: ... Categorie, Fase, Benodigde vaardigheid still free text (board: selects in words)". Kanaal became a select in pipelinq#4829.

## What changes

1. **Categorie** on Edit ticket is picked from the tenant's ticket categories by name and stores the category's key, as New request already does. While the tenant keeps no categories it stays the free-text field it was. A stored category the list does not name stays as its own option.
2. **Benodigde vaardigheid** (`agent_skill`, label "Required skill") is picked from the active skills an admin keeps, by title.
3. Both are form-field components in the registry (`TicketCategoryField`, `SkillField`), mounted by the ticket page's `fieldOverrides` `widget`; the registry contract test checks every such name resolves.

4. **Fase** (`stage`) is picked from the stages of the pipeline the form has chosen (`PipelineStageField`), in the pipeline's order, and writes the stage's order to `stageOrder`. It needs nextcloud-vue to hand a registered field component the form's values (`formData`) and to accept `set-field` for the order (nextcloud-vue#3457).

## Rollback

Revert the PR; stored values are unchanged (keys and titles as before).
