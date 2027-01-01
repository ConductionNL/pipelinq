# A demo access request from zuiddrecht.nl becomes a lead

## Why
The Zuiddrecht demo password is public on the login page. A request form on zuiddrecht.nl lets a
person ask for access, and a Conduction sales colleague follows up. The request has to arrive in
pipelinq as a lead.

## What changes
- A published `demo-access` web form ships next to `website-contact` and `website-partner`
  (`lib/Settings/register.d/26-web-form.json`). It writes a lead with status `open`, source
  `demo-access` and category `Zuiddrecht demo`, the reason as description and the role as notes. The
  person and organisation ride on the submitter fields, so the lead listener matches or creates the
  contact and the client as it does for the other website forms.
- An email address is required; the form needs nothing else to be useful.

## Out of scope
The page and the form on zuiddrecht.nl (portaliq#6049), how the requester then gets access, and
publishing the form on cloud.conduction.nl after release.
