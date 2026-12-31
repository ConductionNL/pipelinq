## ADDED Requirements

### Requirement: The client page can open the client's portal
The client detail page SHALL offer a header action "Open the portal as the client" for a client that names a portal.

#### Scenario: A client with a portal
- GIVEN a client whose portal field is set
- WHEN the client page opens
- THEN the header shows "Open the portal as the client", which opens the portal site

#### Scenario: A client without a portal
- GIVEN a client whose portal field is empty
- WHEN the client page opens
- THEN the action is not shown
