## Why

A contact linked to a portal account must keep that account's subject reference, so a signed-in
resident or client user finds their own records by it. The contact schema already has
`portalSubject`, but nothing wrote it. Ruben decided on 28 Dec 2026 (story #6317): portaliq owns
the link and raises an event on link and unlink; pipelinq writes or clears `portalSubject`.

## What changes

- A listener on two portaliq events, `OCA\Portaliq\Event\PortalSubjectLinkedEvent` and
  `OCA\Portaliq\Event\PortalSubjectUnlinkedEvent`, each carrying `getContactId()` and `getSubjectRef()`.
- Link writes `portalSubject` on the contact, unless another contact already holds that subject.
- Unlink clears it, only while the contact still holds the unlinked subject.
- Portaliq raises the events in its own story (the link action); pipelinq names them by string.

## Out of scope

The link action and the event classes in portaliq.
