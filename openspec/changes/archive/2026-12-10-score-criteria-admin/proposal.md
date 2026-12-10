---
kind: code
depends_on: []
---

# Proposal: score-criteria-admin

The admin page's Algemeen tab draws a **Scorecriteria** card under Leadbeheer on board PqAdmin (design-system `screens-src/zuiddrecht/PqAdmin.dc.html`, section `pq-s-leads`): seven criteria with an on/off switch and editable points ("6 van 7 aan"), a Waardedrempel (euro, 25000) and Gekwalificeerd vanaf (punten, 60), and the line "OpenRegister rekent de score uit bij elke opslag; de lead toont de score met de redenen". Today `qualificationScore` is a fixed JsonLogic `x-openregister-calculations` expression on the lead schema with eight criteria that differ from the board's (contact linked counts; the value threshold is 10000; any close date counts; any description counts), and no admin can change it (live-pipelinq-5 pixel pass, Open item PqAdmin Leadbeheer Scorecriteria).

Decision (coordinator, delegated by Ruben, 8 Dec 2026 07:53Z, COORDINATOR-QUEUE): option (a). The criteria become app config `lead_score_criteria`; saving it rewrites the lead schema's OpenRegister calculation and recalculates the open leads in the background. OpenRegister keeps computing the score on every save, as the board says. REQ-LSCORE moves to the board's seven criteria first.

## What changes

1. **The board's seven criteria** (`LeadScoreCriteria`): value present (10), value above the threshold (20), client linked (15), source referral or partner (15), expected close date within 30 days (10), priority high or urgent (10), description longer than 100 characters (5, off). Value threshold 25000 euro, qualified from 60. Contact linked no longer counts. The defaults ship as a register fragment (`register.d/…-lead-score-criteria.json`, lead 1.13.0 -> 1.14.0).
2. **Saving rewrites the calculation** (`LeadScoreCriteriaService`, `PUT /api/settings/lead-score`, admin only): the set is checked (points 0 to 100, together at most 100 for the criteria that are on; threshold 0 or more; qualified-from 0 to 100), written as the `qualificationScore` expression on the lead schema, stored, and OpenRegister's recompute queue recalculates the open leads. A re-import of the register keeps the stored criteria (`ConfigFileLoaderService`).
3. **The description criterion needs OpenRegister's `length` operator**, which OpenRegister does not have yet; turning it on is refused (409) until OpenRegister offers it. It is off by default, as on the board.
4. **Scorecriteria on Algemeen** after Leadbeheer, and **the explanation follows the set**: the lead score explanation lists the criteria in force (from the page's settings answer) and says when the lead is qualified.

## Out of scope

The board draws one "Lead-instellingen opslaan" button for Leadbeheer and Scorecriteria together; the existing Leadbeheer fields keep their own section and button, Scorecriteria has its own. The score bands of the list and the card (high from 70, medium from 40) stay as REQ-LSCORE-001 sets them.

## Rollback

Delete the app-config key `lead_score_criteria` and re-import the register: the shipped defaults apply again.
