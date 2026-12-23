#!/usr/bin/env bash
#
# Runs after `wp-env start` (see lifecycleScripts.afterStart in .wp-env.json
# and the .wp-env.e2e*.json configs). Hands bin/wp-env-configure.sh to the cli
# container in a single `wp-env run`, since every run is a separate Docker
# exec. A matrix site, named by its multilingual plugin, gets
# bin/wp-env-configure-multi-domain.sh instead, which runs that script and then
# sets up the plugin's language domains.
#
# Usage: bin/wp-env-setup.sh [wp-env config file] [polylang|translatepress|wpml]
set -euo pipefail

config_args=()
if [[ $# -gt 0 ]]; then
	config_args=( "--config=$1" )
fi

# wp-env mounts the project as wp-content/plugins/<directory name>.
plugin_dir="wp-content/plugins/$( basename "$PWD" )"

configure=( bin/wp-env-configure.sh )
if [[ $# -gt 1 ]]; then
	configure=( bin/wp-env-configure-multi-domain.sh "$2" )
fi

# The ${a[@]+...} form: macOS still ships bash 3.2, where an empty array
# trips `set -u`.
npx wp-env ${config_args[@]+"${config_args[@]}"} run cli --env-cwd="$plugin_dir" bash "${configure[@]}"
