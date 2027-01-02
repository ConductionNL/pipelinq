## ADDED Requirements

### Requirement: A demo access request gets an automatic answer

Pipelinq SHALL ship a disabled OpenRegister flow on the lead schema that, once adopted and enabled,
mails the requester of every `demo-access` lead without an answer a Dutch message with the sign-in
address https://cloud.zuiddrecht.nl, the demo password and the demo accounts (pieter, marieke, sanne,
hanneke, communicatie, beheer, nieuw). The flow SHALL send only to the address on the lead, SHALL record
on the lead when the answer was sent (`autoReplySentAt`) and SHALL add a note to the lead saying so.
A lead that carries `autoReplySentAt` SHALL NOT be answered again. Each lead SHALL be sent, stamped
and noted on its own: a lead whose mail fails SHALL stay unstamped and SHALL NOT stop the others.

#### Scenario: A request gets an answer
- **GIVEN** the `demo-access` web form of pipelinq is installed on cloud.conduction.nl and zuiddrecht.nl posts to it
- **AND** the flow `Answer a demo access request` is adopted and enabled
- **WHEN** a visitor sends the form on https://zuiddrecht.nl/demo-toegang
- **THEN** a lead appears in pipelinq on cloud.conduction.nl, and within a few minutes the requester receives a Dutch mail with the sign-in address and the access details
- @e2e exclude a real mail needs a live instance, a mailbox and the secret; DemoAccessAnswerFlowTest::testTheMailGoesToTheRequesterWithTheAccessDetails and testTheReadFindsUnansweredDemoAccessLeads cover the shipped definition (phpunit), the end-to-end run is a task after release

#### Scenario: The lead records the answer
- **GIVEN** a handled request
- **WHEN** a colleague opens the lead
- **THEN** it shows that the answer was sent, and when
- @e2e exclude covered by DemoAccessAnswerFlowTest::testTheLeadCarriesTheAnswerTime and testTheStepsRunInOrder (phpunit): the flow stamps autoReplySentAt and adds a note, whose time the timeline shows

#### Scenario: An answered request is not answered again
- **GIVEN** a `demo-access` lead with `autoReplySentAt` set
- **WHEN** the flow runs
- **THEN** it does not read that lead and sends nothing for it
- @e2e exclude covered by DemoAccessAnswerFlowTest::testTheReadFindsUnansweredDemoAccessLeads (phpunit)

#### Scenario: One failed mail does not resend the others
- **GIVEN** two unanswered requests, and the mail to the first one fails
- **WHEN** the flow runs
- **THEN** the second requester gets the answer and that lead is stamped, the first lead stays unstamped, and the next run tries only the first again
- @e2e exclude covered by MailAccountSendNodeTest::testEachLeadIsSentAndPassedOnByItself and DemoAccessAnswerFlowTest::testTheStepsRunInOrder (phpunit)

### Requirement: The answer is sent from a mailbox in the Mail app

The flow SHALL send the answer from the Nextcloud Mail app mailbox whose address is the pipelinq
setting `flow_mail_sender_address` (support@conduction.nl when unset), held by the Nextcloud user in
`flow_mail_sender_user`, through Nextcloud's mail provider API. It SHALL NOT send through the system
mailer or the instance's SMTP settings, and SHALL NOT fall back to them. When no mail provider is
installed, the setting `flow_mail_sender_user` is empty, that user does not exist, or the user has no
mailbox for the address, the step SHALL fail before it sends anything, and no lead SHALL be stamped.

#### Scenario: The answer comes from the support mailbox
- **GIVEN** `flow_mail_sender_user` names the user whose Mail app holds support@conduction.nl
- **WHEN** the flow answers a request
- **THEN** the mail is sent from support@conduction.nl through that mailbox, and the lead is stamped
- @e2e exclude covered by MailAccountSendNodeTest::testAFoundMailboxSendsEachLeadAndPassesItOn (phpunit); a live send needs the Mail app account on the instance

#### Scenario: No mailbox, no mail, no stamp
- **GIVEN** no mail provider, no `flow_mail_sender_user`, an unknown user, or a user without a mailbox for the address
- **WHEN** the flow finds an unanswered request
- **THEN** the step fails with a message saying what is missing, nothing is sent, the lead stays unstamped, and the next run tries again
- @e2e exclude covered by MailAccountSendNodeTest::testNoProviderFailsBeforeSending, testNoUserSettingFailsBeforeSending, testAnUnknownUserFailsBeforeSending and testAnUnknownAddressFailsBeforeSending (phpunit)

### Requirement: The access details come from a secret setting on the instance

The demo password SHALL NOT appear in any repository or in the flow definition. The flow SHALL read it
from the pipelinq setting `flow_secret_demo_access_password` through the `pipelinq.secret-setting`
step, which reads only settings named `flow_secret_<name>`, is offered to administrators only, and
stops the run when the setting is empty. The password SHALL leave the items before the lead is written.

#### Scenario: The password lives in one place
- **GIVEN** the answer flow
- **WHEN** its definition or any repo is read
- **THEN** the password is not in it; the flow reads it from a secret or an app setting on cloud.conduction.nl
- @e2e exclude covered by DemoAccessAnswerFlowTest::testThePasswordComesFromTheSecretSetting and testThePasswordIsNeverWrittenToTheLead, and SecretSettingNodeTest::testTheSettingLandsOnEveryItem (phpunit)

#### Scenario: No password, no mail
- **GIVEN** the setting `flow_secret_demo_access_password` is not set
- **WHEN** the flow finds an unanswered request
- **THEN** the run stops before the mail step with a message naming the occ command, the lead stays unanswered, and the next run tries again
- @e2e exclude covered by SecretSettingNodeTest::testAnUnsetSettingStopsTheRun (phpunit)
