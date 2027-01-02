## Tasks

- [x] Set `priority: urgent` on a request ticket of type `storing`, server side (`OutagePriorityCreatingListener`)
- [x] If the client's contract names a highest priority it may report, use that instead of `urgent` (`highestReportPriority` on the contract, read by `ContractReportPriorityCap`)
- [x] Unit tests for the three scenarios (`OutagePriorityCreatingListenerTest`)
