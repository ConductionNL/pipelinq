# Berichtenbox requests are signed with the tenant's key

## Why

`LogiusConnector::signRequest` returned `base64(sha256(body))` when no PKI-overheid key was configured. Anyone can recompute that digest, so it is no signature at all. `BerichtenboxService` already refuses to dispatch without a key, but the connector itself still produced the placeholder for any other caller. The signature was also computed over one JSON encoding of the body while the request posted the same encoding by a separate call, so nothing tied the signed bytes to the sent bytes.

Ruben decided on 27 Dec 2026 (pipelinq#5668) to split the story: drop the keyless fallback and sign the exact request now, and prove the profile against the Logius sandbox as a separate story once access exists.

## What changes

- `signRequest` refuses without a key instead of returning a digest.
- The signed bytes and the posted bytes come from one function, `LogiusConnector::canonicalBody`.
- A dispatch without certificate or key still goes to retry or failed with its reason (unchanged).

## Out of scope

- Proving the signature against the Logius sandbox, and matching header names to the current Logius interface specification once it is available (a follow-up story).
