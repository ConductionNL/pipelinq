## Decisions

1. **A field, not a relation.** `client.portal` is a string slug. Portaliq owns portals; pipelinq
   only names one. The select's options come from portaliq's published portals through the same
   integration pipelinq already uses for articles (`src/services/portaliqArticles.js` reads
   whether portaliq is enabled); without portaliq the field is hidden.
2. **The action is generic.** The module that draws it is named for what it does
   (`portalAccountActions.js`, `PortalAccountDialog.vue`) and takes the object, the portal and the
   address. Nothing in it names a client kind or a procedure.
3. **Claim fields map the contact to its client.** The ask carries
   `claimFields: {clientId: "client", contactId: "id"}`, so the portal's ClientContactLink and the
   ticket views find the client without asking pipelinq again.
4. **Gated on portaliq's answer.** No portal on the client, portaliq disabled, or no
   `portal.provision` right: no button. An instance that never sets a client's portal shows
   nothing new.
5. **Staff never see a password.** The dialog confirms the address and says an invitation goes
   there; the answer carries `state: invited`.
