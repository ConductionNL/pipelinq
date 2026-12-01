# Design
The ref is built from the cast's KVK number with an inline `{{cast:<org>.kvk}}` token, so the two apps' sets agree
without a shared table, and a new cast company gets its ref by the same rule. Persons have no KVK number and get a
fixed sequence. Both sets document the scheme in their `$comment`.
