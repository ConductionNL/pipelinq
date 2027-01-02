# Tasks

- [ ] Replace `authenticated` in read, update and delete on `lead` and `ticket` with the staff group (read it from app config).
- [ ] Check the other pipelinq schemas that hold other organisations' data (client, contact, request, contactMoment) for the same pattern.
- [ ] Add a repair step on update, so existing instances get the narrowed rights.
- [ ] Tests: a portal account gets nothing, staff get everything, and the public submit still works.
