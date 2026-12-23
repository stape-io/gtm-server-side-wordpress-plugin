#!/usr/bin/env bash
#
# Unzips the paid plugins a matrix site needs into tests/e2e/matrix-plugins/,
# where its .wp-env.e2e.<plugin>.json maps them from. The zips live in the
# private repository stape-io/gtm-server-side-wordpress-plugin-ci, since their
# licences don't allow them here. Each one must match its line in
# tests/e2e/matrix-plugins.sha256, which pins the version.
#
# CI checks that repository out into tests/e2e/matrix-plugins/.repo with a
# deploy key. Locally the script clones it there over SSH, which needs read
# access to it. A plugin already unzipped from the pinned zip is left as it is.
#
# Usage: bin/fetch-matrix-plugins.sh <plugin folder>...
set -euo pipefail

if [[ $# -eq 0 ]]; then
	echo "Usage: $0 <plugin folder>..." >&2
	exit 1
fi

dir='tests/e2e/matrix-plugins'
repo="$dir/.repo"
remote='git@github.com:stape-io/gtm-server-side-wordpress-plugin-ci.git'
pins='tests/e2e/matrix-plugins.sha256'

sha256() {
	if command -v sha256sum > /dev/null; then
		sha256sum "$1" | cut -d ' ' -f 1
	else
		shasum -a 256 "$1" | cut -d ' ' -f 1
	fi
}

for plugin in "$@"; do
	pin="$( grep -E "^[0-9a-f]{64}  $plugin/" "$pins" || true )"
	if [[ -z "$pin" ]]; then
		echo "$pins has no zip for $plugin." >&2
		exit 1
	fi
	hash="${pin%%  *}"
	zip="${pin#*  }"

	if [[ "$( cat "$dir/$plugin/.zip-sha256" 2> /dev/null )" == "$hash" ]]; then
		echo "==> $plugin: unzipped from $zip"
		continue
	fi

	if [[ ! -f "$repo/$zip" ]]; then
		if [[ -d "$repo/.git" ]]; then
			git -C "$repo" pull --quiet --ff-only
		else
			echo "==> Cloning the paid plugins repository"
			git clone --quiet --depth 1 "$remote" "$repo"
		fi
	fi
	if [[ ! -f "$repo/$zip" ]]; then
		echo "$zip is not in $remote." >&2
		exit 1
	fi

	actual="$( sha256 "$repo/$zip" )"
	if [[ "$actual" != "$hash" ]]; then
		echo "$zip has sha256 $actual; $pins pins $hash." >&2
		exit 1
	fi

	rm -rf "${dir:?}/$plugin"
	unzip -q "$repo/$zip" "$plugin/*" -d "$dir"
	echo "$hash" > "$dir/$plugin/.zip-sha256"
	echo "==> $plugin: unzipped from $zip"
done
