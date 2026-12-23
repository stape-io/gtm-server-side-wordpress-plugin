#!/usr/bin/env bash
#
# Runs the PHPUnit suite (tests/phpunit/) in the cli container of the wp-env
# site defined by .wp-env.phpunit.json: a plain WordPress with only this plugin.
# Starts that site when it isn't running and installs the Composer dev
# dependencies there, so PHP and Composer come from the container.
#
# Usage: bin/phpunit.sh [phpunit arguments], e.g. --filter PluginTest
set -euo pipefail

config=.wp-env.phpunit.json

# wp-env mounts the project as wp-content/plugins/<directory name>.
plugin_dir="wp-content/plugins/$( basename "$PWD" )"

npx wp-env --config="$config" start
# Not `composer install`: composer.lock isn't committed, and a checkout's old one
# stops the install once composer.json asks for another WordPress version.
npx wp-env --config="$config" run cli --env-cwd="$plugin_dir" composer update --no-interaction --no-progress
npx wp-env --config="$config" run cli --env-cwd="$plugin_dir" vendor/bin/phpunit -- "$@"
