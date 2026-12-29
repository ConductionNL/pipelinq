# Tasks

- [x] 1. Give the ticket reply action (`lib/Portal/PortalTicketReply.php`) its own limit of 50 MB instead of `PortalRequestSteps::MAX_SIZE_MB` (20 MB, which stays for a new request).
- [x] 2. Check that the server side accepts the larger upload for this action, and raise it there too if it refuses.
- [x] 3. Unit test that the reply action declares 50 MB and a new request keeps 20 MB.
