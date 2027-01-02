## 1. Flow
- [x] 1.1 Ship the flow `Answer a demo access request` on the lead schema in `lib/Settings/register.d/95-lead-demo-access-answer.json`: schedule every five minutes as `admin`, read unanswered `demo-access` leads, mail the requester, stamp `autoReplySentAt`, add a note
- [x] 1.2 Add the optional lead property `autoReplySentAt`
- [x] 1.3 Write the Dutch mail with the writing skill: u-form, short, no em-dashes

## 2. Secret
- [x] 2.1 Add the `pipelinq.secret-setting` step: reads only `flow_secret_<name>`, admin scope only, stops on an empty value or a value a template would escape
- [x] 2.2 Register the step in `PipelinqFlowNodeListener`

## 3. Tests and docs
- [x] 3.1 Unit tests for the step (SecretSettingNodeTest) and the shipped flow (DemoAccessAnswerFlowTest)
- [x] 3.2 Document the flow and the operator steps in docs/Features/website-enquiry.md

## 4. After release (operator, on cloud.conduction.nl)
- [ ] 4.1 Set the password: `occ config:app:set pipelinq flow_secret_demo_access_password --sensitive --value='<password>'`
- [ ] 4.2 Signed in as `admin`, check the flow has a published version, then adopt and enable it
- [ ] 4.3 Send one test request from zuiddrecht.nl to a test mailbox and check the mail, the stamp and the note
