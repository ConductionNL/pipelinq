# Call duration as a clock

## Why
The contact moment page shows the call's stored ISO-8601 duration raw ("PT4M12S"). Board PqContactMoment draws a
call timer, "04:12".

## What changes
- A generic cell formatter `callClock` (`isoDurationClock`): an ISO-8601 duration as `mm:ss`, or `h:mm:ss` from an hour
  on. Anything that is not an ISO duration shows as stored.
- `TicketDetail`'s data widget formats `duration` with it.
