#!/usr/bin/env bash
# SPDX-License-Identifier: EUPL-1.2
# Runs the example-set validator tests the way CI does: with jsonschema installed and
# OpenRegister's main checked out, so the tests that read its schemas run instead of skipping.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

python3 -m pip install --user --quiet jsonschema

if [ -z "${OPENREGISTER_ROOT:-}" ]; then
	tmp="$(mktemp -d)"
	trap 'rm -rf "$tmp"' EXIT
	git clone --quiet --depth 1 --single-branch --branch main https://github.com/ConductionNL/openregister "$tmp/openregister"
	export OPENREGISTER_ROOT="$tmp/openregister"
fi

cd "$root"
python3 -I -m unittest discover -s tests/example-sets -p 'test_*.py'
