# Tasks

- [x] `SettingsController::pageAnswer()`: the settings answer without the OpenRegister-backed `screenPopPossible`
- [x] `DashboardController::page()` carries `pageAnswer()` as the `settings` initial state
- [x] Unit tests: the page never calls `SettingsController::index()`, and `pageAnswer()` asks no container service
