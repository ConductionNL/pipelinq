# Tasks

- [x] 1. Listener and deferred work that resume a waiting parent ticket on a client's inbound portal reply (`lib/Listener/TicketClientReplyListener.php`, work in `lib/Service/Support/TicketClientReplyWork.php`).
- [x] 2. Register it with the ticket listeners (`TicketHandlingListenerRegistrar`) and the deferred-handler map (`DeferredHandlers`).
- [x] 3. Unit tests (`tests/Unit/Listener/TicketClientReplyListenerTest.php`).
- [x] 4. OpenSpec change with the story's scenarios.
