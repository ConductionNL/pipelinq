#!/usr/bin/env bash
# SPDX-License-Identifier: EUPL-1.2
# Runs the example-set validator tests the way CI does: with jsonschema installed and
# OpenRegister's main checked out, so the tests that read its schemas run instead of skipping.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# A virtual environment in the temp directory, so a runner whose system Python is externally managed works too.
python3 -m venv "$tmp/venv"
"$tmp/venv/bin/python" -m pip install --quiet jsonschema

if [ -z "${OPENREGISTER_ROOT:-}" ]; then
	git clone --quiet --depth 1 --single-branch --branch main https://github.com/ConductionNL/openregister "$tmp/openregister"
	export OPENREGISTER_ROOT="$tmp/openregister"
fi

cd "$root"
"$tmp/venv/bin/python" -I -m unittest discover -s tests/example-sets -p 'test_*.py'
