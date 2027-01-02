# send-message Specification

## Purpose

The send message dialog (board PqSendMessage) says per channel whether the contact consented, and only an opt-in reads as fine.

## Requirements

### Requirement: An unknown consent reads as unknown

The consent line under the channel switch SHALL use the ok tone only when the contact opted in on that channel. When the
consent is unknown, the line SHALL use the warning tone, also when sending on that channel is allowed.

#### Scenario: SMS to a contact without a recorded consent
@e2e exclude covered by tests/vitest/sendMessageBoardDialog.spec.js 'draws an unknown consent that still allows sending as unknown, not in the ok tone' and 'keeps sending possible while the SMS consent is unknown' and 'writes "sms" in the Dutch sentence' (vitest): picking SMS for an unknown consent draws 'Consent for SMS: unknown' in the warning tone without the legal-basis block, the Send action stays enabled once a message is typed, and the nl catalogue reads 'Toestemming voor sms: {state}' with unknown as 'onbekend'; treating anything but opted-in as blocked fails it.

- **GIVEN** a contact whose SMS consent is unknown
- **WHEN** the employee picks SMS
- **THEN** the line SHALL read "Toestemming voor sms: onbekend" in the warning tone, and sending SHALL stay possible
