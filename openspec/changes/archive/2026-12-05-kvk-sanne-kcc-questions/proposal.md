# Sanne's KCC questions in the kvk example set

## Why
Boards kvk/Dashboard and kvk/LpStart show three open KCC questions for Sanne Verhoeven (registratie): Tim Bos about the
deregistratie letter (Esmée Vos waits, due today), the notary about the UBO filing (mail, yesterday) and Sem de Bruijn's
callback request. In the set every question is Esmée's or Bas's, so Sanne's "vragen van het KCC" reads 0, the KCC list
is empty for her and "Vandaag eerst" has no question.

## What changes
- kvk.json: three request tickets assigned to Sanne: KC-2026-2232 (in progress, due today 17:00, case HR-2026-0388),
  KC-2026-2233 (new, mail, due in 9 days, case HR-2026-0399), KC-2026-2234 (new, phone, due in 10 days). Date offsets only.
- KvkExampleSetTest: Sanne has exactly these three open questions.

Example data of the kvk set only; no code, no other set changes.
