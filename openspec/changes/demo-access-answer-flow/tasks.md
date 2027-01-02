## 1. Flow
- [x] 1.1 Ship the flow `Answer a demo access request` on the lead schema in `lib/Settings/register.d/95-lead-demo-access-answer.json`: schedule every five minutes as `admin`, read unanswered `demo-access` leads, mail the requester, stamp `autoReplySentAt`, add a note
- [x] 1.2 Add the optional lead property `autoReplySentAt`
- [x] 1.3 Write the Dutch mail with the writing skill: u-form, short, no em-dashes

## 2. Secret
- [x] 2.1 Add the `pipelinq.secret-setting` step: reads only `flow_secret_<name>`, admin scope only, stops on an empty value
- [x] 2.2 Register the step in `PipelinqFlowNodeListener`

## 3. Mail from the Mail app
- [x] 3.1 Add the `pipelinq.mail-account-send` step: sends each item from the Mail app mailbox in `flow_mail_sender_address` and `flow_mail_sender_user` through `OCP\Mail\Provider\IManager`, never the system mailer; only sent items continue
- [x] 3.2 Replace OpenRegister's mail step in the shipped flow with it, so each lead is sent and stamped on its own

## 4. Tests and docs
- [x] 4.1 Unit tests for the steps (SecretSettingNodeTest, MailAccountSendNodeTest) and the shipped flow (DemoAccessAnswerFlowTest)
- [x] 4.2 Document the flow and the operator steps in docs/Features/website-enquiry.md

## 5. After release (operator, on cloud.conduction.nl)
- [ ] 5.1 Set the password: `occ config:app:set pipelinq flow_secret_demo_access_password --sensitive --value='<password>'`
- [ ] 5.2 Set the sending mailbox: `occ config:app:set pipelinq flow_mail_sender_user --value='<user who holds support@conduction.nl in Mail>'` (and `flow_mail_sender_address` only if it is not support@conduction.nl)
- [ ] 5.3 Signed in as `admin`, check the flow has a published version, then adopt and enable it
- [ ] 5.4 Send one test request from zuiddrecht.nl to a test mailbox and check the mail, the stamp and the note
