# Contacts UID store-back

## Why
A client whose linked Nextcloud contact card is gone was given a new card under the same UID, and the link was never rewritten. A deleted UID came back, and the client kept pointing at a stale value.

## What changes
When write-back finds that the card named by `contactsUid` is in no addressbook, it creates a card under a fresh UID and stores that UID back on the client. A card that exists keeps its UID. The fresh UID is derived from the client id and the stale UID, so a save whose store-back failed finds the card again instead of making a second one. The contact-first path (`writeVcard`) is unchanged.
