## Why

cloud.conduction.nl gets a dashboard for Conduction's own staff (launchpad template `conduction`, board conduction/LpToday) and two client portals on the same instance, Mijn Conduction (boards conduction/Pt*) and Mijn commonground.nu (boards commonground/Pt*). Both portals share one client list. Without data the pipelinq lists on the dashboard hide and the portals are empty. OpenRegister ships the cast of a new `conduction` set; pipelinq adds its part.

## What changes

- `lib/Settings/example-sets/conduction.json`: nine clients with the segments the boards print, sixteen contact persons, five contracts, four SLA policies (register `sla`), twelve ticket categories open to clients, the pipeline Uitbreidingen bij klanten with the lead Uitbreiding met Decidiq and Noor's task, the open and recent tickets of Zuiddrecht, Delft, Hoeksche Waard, Veldhuis Engineering and Noorderwaard with the boards' references, PqCustomer's four contact moments and the portal messages. The services team is the CRM group. Every date is an offset from the boards' day.
- `lib/Settings/example-sets/conduction.d/10-zuiddrecht-history.json`: Zuiddrecht's 37 earlier resolved tickets and 31 earlier contact moments, so the boards' counts hold (44 tickets, 41 resolved, 42 contact moments).
- `lib/Settings/register.d/99-zz-sales-contract-in-pipelinq-register.json`: lists `salesContract` in the pipelinq register. It was declared as a schema but no register listed it, so `occ openregister:example-set:install` refused every contract of a set ("this instance has no schema salesContract in a register pipelinq", seen on a fresh instance) and the portal's clientContracts collection could not find it either.
- `tests/Unit/Settings/ConductionExampleSetTest.php`: the counts and rows the boards show. `ExampleSetRegisterMembershipTest` covers the conduction set and the contract schema's membership.

## Impact

Data and one register membership, no code. Inert until the cast lands in OpenRegister (`lib/Settings/example-sets/conduction.json` there). Conduction is named only in the data files.
