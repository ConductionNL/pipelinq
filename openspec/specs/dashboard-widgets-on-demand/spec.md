# dashboard-widgets-on-demand Specification

## Purpose
pipelinq's Nextcloud Dashboard widgets load their code only when the Dashboard draws one of them, so a Dashboard without pipelinq widgets pays nothing for them.

## Requirements

### Requirement: A Dashboard without pipelinq widgets loads none of their code

pipelinq's Nextcloud Dashboard widgets SHALL load Vue, pinia, their
components, nextcloud-vue and the library stylesheet only when the Dashboard
draws a pipelinq widget. The scripts every Dashboard loads for them SHALL only
register the widget ids with `OCA.Dashboard`.

#### Scenario: No pipelinq widget on the layout

- **GIVEN** a user whose Dashboard layout holds no pipelinq widget
- **WHEN** the Dashboard loads
- **THEN** pipelinq-shared-nc-vue.js, pipelinq-shared-vendor.js and css/nextcloud-vue.css are not requested

#### Scenario: A pipelinq widget on the layout

- **GIVEN** a user whose Dashboard layout holds the my leads widget
- **WHEN** the Dashboard draws it
- **THEN** its component loads, the library stylesheet is linked once, and the widget renders as before
