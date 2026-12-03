// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The segment form's rule editor, declared in the manifest
// (src/manifest.d/75-marketing-blasts.json): the fields a condition may name
// follow the form's audience, and the operators follow the field. Both are
// registered on CnAppRoot (src/registry.js) by name, since a manifest cannot
// hold a function.
//
// @spec openspec/specs/marketing-ui/spec.md#requirement-a-segment-groups-its-rules

import { translate as t } from '@nextcloud/l10n'
import { fieldOptionsFor } from './segmentFieldOptions.js'
import { segmentOperatorsFor } from './segmentOperators.js'

/**
 * The fields a condition may name, for the form's audience, labels translated.
 *
 * @param {object} values The form's values; `entityType` is the audience.
 * @return {Array<{value: string, label: string, type: string}>} The fields.
 *
 * @spec openspec/specs/marketing-ui/spec.md#requirement-a-segment-groups-its-rules
 */
export function segmentConditionFields(values) {
	return fieldOptionsFor(values?.entityType || 'contact').map((option) => ({
		...option,
		label: t('pipelinq', option.label),
	}))
}

/**
 * The operators of a field, labels translated.
 *
 * @param {object|undefined} field The field option.
 * @return {Array<{value: string, label: string}>} The operators.
 *
 * @spec openspec/specs/marketing-ui/spec.md#requirement-a-segment-groups-its-rules
 */
export function segmentConditionOperators(field) {
	return segmentOperatorsFor(field).map((option) => ({
		value: option.value,
		label: t('pipelinq', option.label),
	}))
}
