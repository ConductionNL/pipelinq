## Why

workspace-demo's `business` setup shows a fictitious installation company, Zuidwaard Installatietechniek, in the Zuiddrecht region. Its sales live in pipelinq: customers, leads and quotes for heat pumps, solar panels and maintenance. OpenRegister ships the cast (openregister#11603); pipelinq adds its part.

## What changes

- `lib/Settings/example-sets/zuidwaard.json`, 66 objects: five households and three organisations as clients with the organisations' contacts, the pipeline Verkoop installaties with eight leads and their product lines, five quotes with their lines (two sent, two accepted, one draft), four follow-up tasks and a small catalogue (heat pumps, solar panels, maintenance). The sales group is the CRM group. All dates are offsets.
- `tests/Unit/Settings/ZuidwaardExampleSetTest.php`: every lead sits at a stage of the pipeline, a lead is worth its lines, a quote adds up.

## Impact

Data only, no code. Inert until the cast lands in OpenRegister.
