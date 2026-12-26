#!/usr/bin/env bash
# Generate an image with OpenRouter models. All logic is in make_image.php.
# Run ./make_image.sh --help for the options.
set -euo pipefail

dir="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")" && pwd)"

if ! command -v php >/dev/null; then
    echo "Error: PHP is not installed or not in PATH." >&2
    exit 1
fi

exec php "$dir/make_image.php" "$@"
