# Tasks: programme-cycles-are-planninq-iterations

## 1. Register and settings (story ConductionNL/pipelinq#6381)
- [x] 1.1 Drop `programmeCycle` from `register.d/62-programme-portfolio.json`; `programmeTask.cycle` names a planninq iteration
- [x] 1.2 Drop `programmeCycle` from SettingsLoadService and the `programmeCycle_schema` key from SettingsService

## 2. Manifest
- [x] 2.1 Cycles widgets read planninq `iteration` filtered on `programme`, with `requiredApp: planninq`, read-only
- [x] 2.2 The task lists resolve `cycle` from planninq's `iteration`

## 3. Server
- [x] 3.1 Remove the close endpoint, `closeCycle` and `snapshotFor`; the chart reads the iteration
- [x] 3.2 OpenAPI and Newman without the close endpoint

## 4. Data and tests
- [x] 4.1 Example set and mock register without cycles
- [x] 4.2 PHPUnit and Vitest updated
