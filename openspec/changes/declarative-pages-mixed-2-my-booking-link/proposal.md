# The MyBookingLink page as a settings page

## Why

`MyBookingLink` on `/booking-link` is a routed `type: "custom"` page whose 489-line view builds three settings sections by hand. The library's settings page now has endpoint-backed sections and registered section components, so the page can be declared (pipelinq#7000, split from pipelinq#6514).

## What changes

- `MyBookingLink` becomes a `type: "settings"` page in `src/manifest.d/80-appointment-booking-admin.json` with three sections.
- **What the other person can choose** is an endpoint section: it loads from and saves to `/apps/pipelinq/api/booking-link/choices` (PUT), with radio fields for duration, window and how, and a note that the calendar stays private. It now saves with the section's Save button instead of on every click.
- **Send a link** is `BookingLinkSection`, a registered section component with the link, Copy, Send by email and switching the link off. A settings field cannot show a read-only link with Copy or a mailto button.
- **Booked through the link** is `BookedThroughLinkSection`, a registered section component that lists the bookings from `/apps/pipelinq/api/booking-link/bookings`.
- `src/views/bookings/MyBookingLink.vue` and its registry entry are removed; its spec now mounts the two components and asserts the manifest.

## Impact

`src/manifest.d/80-appointment-booking-admin.json`, `src/registry.js`, two new components under `src/components/bookings/`, the booking link spec. The controllers and their rights checks are unchanged.
