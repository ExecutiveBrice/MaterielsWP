#!/usr/bin/env bash
set -euo pipefail

script="$(dirname "${BASH_SOURCE[0]}")/build.py"

if python3 --version >/dev/null 2>&1; then
    exec python3 "$script" "$@"
elif py -3 --version >/dev/null 2>&1; then
    exec py -3 "$script" "$@"
elif python --version >/dev/null 2>&1; then
    exec python "$script" "$@"
fi

printf '%s\n' 'Python 3.9 ou ultérieur est requis pour construire le ZIP.' >&2
exit 1
