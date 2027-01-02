# The conversation names the files a post came with

## Why
Board conduction/PtTicket draws a file chip ("schermafbeelding-indexeren.png") under the client's post in a ticket's conversation. A portal client can already attach files to a request and to a reply (`PortalRequestAttachments`, `PortalMessageReply`): they are stored on that ticket in OpenRegister and listed in its `attachmentIds`. The conversation (`RequestConversation`) never said so, so the client could not see what they had sent.

## What changes
- A conversation entry carries `files`, the names of the files stored on the ticket that holds the post (the request for its opening post, the interaction for a reply), in the order the ticket lists them. Only names leave the server; file ids, paths and contents stay back. An id the ticket lists but OpenRegister does not hold on that ticket is left out.
- An entry without files has no `files` key, so the entry shape is unchanged for every existing post.
- portaliq draws `files` as chips under the post (separate PR in portaliq).

## Out of scope
Downloading a file from the portal. The chip names the file; a download needs its own route and access check.
