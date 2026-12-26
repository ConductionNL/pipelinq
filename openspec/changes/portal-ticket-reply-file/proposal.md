# Portal ticket reply accepts an optional file

A client replying on a ticket in a portal can add one file, such as a screenshot, to the reply. Story: ConductionNL/pipelinq#5717. It unblocks ConductionNL/portaliq#5348.

The reply action declares an optional `attachmentIds` file field with the same config as the request form's attachments. The portal's signed-in action submit stores a posted file on the created interaction (portaliq).
