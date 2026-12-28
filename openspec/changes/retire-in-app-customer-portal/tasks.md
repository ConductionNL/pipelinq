# Tasks

## 1. Inventory (#6319)

- [x] 1.1 Walk the in-app portal files and build the keep / remove / move table, one row per file with its slice (`design.md`, Files)
- [x] 1.2 List the in-app routes (58 `portal*` routes) with their Portaliq equivalent or drop reason (`design.md`, Routes)
- [x] 1.3 Write this change with the removal delta on `customer-portal`
- [x] 1.4 Say whether the booking portal belongs to the in-app portal or stays (`design.md`, The booking portal stays)
- [ ] 1.5 Comment on #1339 that this retirement supersedes it
- [ ] 1.6 Post the table on #6320, #6321 and #6322

## 2. Removal (#6320, #6321, #6322)

- [ ] 2.1 #6320 removes the login and account rows
- [ ] 2.2 (audit and delegation endpoints done; tenant-config, services and register files remain) #6321 removes the administration, tenant, delegation, audit, export and cleanup rows
- [ ] 2.3 #6322 removes the data screens and their services, splits `PortalRequestAttachments`, narrows the page shell and `ResidentViewController`, and moves the receivers out of the in-app area
- [ ] 2.4 Archive this change once the three slices have merged
