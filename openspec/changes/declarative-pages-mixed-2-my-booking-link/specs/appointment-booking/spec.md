## ADDED Requirements

### Requirement: My booking link is a declared settings page
The system MUST declare `MyBookingLink` (route `/booking-link`) as a `type: "settings"` page with no page component of its own. It MUST offer the user's link with Copy, Send by email and switching the link off, the choices the other person can make (duration, window, how) loaded from and saved to the booking link choices endpoint, and the appointments booked through the link.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `MyBookingLink` entry is read
- **THEN** its type is `settings`, it names no component, and `MyBookingLinkView` is not registered

#### Scenario: Every function stays reachable
- **GIVEN** the page is open
- **WHEN** the user copies the link, sends it by email, switches it off, changes a choice or reads the bookings
- **THEN** each works through the same endpoints as before, with the same rights check
